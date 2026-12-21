<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace TYPO3\CMS\Filelist\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Tests\Functional\Domain\Repository\Fixtures\QueryCountingMiddleware;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Filelist\Event\AfterFileListRowPreparedEvent;
use TYPO3\CMS\Filelist\FileList;
use TYPO3\CMS\Filelist\Matcher\Matcher;
use TYPO3\CMS\Filelist\Matcher\ResourceFileTypeMatcher;
use TYPO3\CMS\Filelist\Matcher\ResourceFolderTypeMatcher;
use TYPO3\CMS\Filelist\Type\SortDirection;
use TYPO3\CMS\Filelist\Type\ViewMode;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileListTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filelist'];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'globalDriverMiddlewares' => [
                'typo3-tests/query-counting' => ['target' => QueryCountingMiddleware::class],
            ],
        ],
    ];

    /**
     * @var array<string, non-empty-string>
     */
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/filelist/Tests/Functional/Fixtures/textfile.txt' => 'fileadmin/textfile.txt',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_recycler_', true);
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/folder-one', true);
        parent::tearDown();
    }

    #[Test]
    public function sortingByReferencesQueriesEachFileOnlyOnce(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $connection = $this->getConnectionPool()->getConnectionForTable('sys_refindex');
        $files = [];
        $referencedFileUids = [];
        for ($uid = 1; $uid <= 100; ++$uid) {
            $files[$uid] = new File(['uid' => $uid, 'name' => "file-$uid.txt"], $storage);
            if ($uid % 3 === 0) {
                $connection->insert('sys_refindex', [
                    'hash' => md5((string)$uid),
                    'tablename' => 'tt_content',
                    'ref_table' => 'sys_file',
                    'ref_uid' => $uid,
                ]);
                $referencedFileUids[] = $uid;
            }
        }
        $request = new ServerRequest('http://localhost/');
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $fileList = new class ($request) extends FileList {
            public function sortResources(array $resources, string $sortField): array
            {
                return parent::sortResources($resources, $sortField);
            }
        };
        $fileList->sortDirection = SortDirection::ASCENDING;

        $queryCountBeforeSort = QueryCountingMiddleware::$count;
        $sorted = $fileList->sortResources($files, '_REF_');
        $queryCount = QueryCountingMiddleware::$count - $queryCountBeforeSort;

        $unreferencedFileUids = array_diff(array_keys($files), $referencedFileUids);
        self::assertSame([...$unreferencedFileUids, ...$referencedFileUids], array_keys($sorted));
        self::assertSame(100, $queryCount);
    }

    #[Test]
    public function afterFileListRowPreparedEventIsTriggered(): void
    {
        /** @var Container $container */
        $container = $this->getContainer();
        $container->set(
            'after-file-list-row-prepared-event-listener',
            static function (AfterFileListRowPreparedEvent $event) {
                $data = $event->getData();
                $data['name'] = 'NEW NAME';
                $event->setData($data);

                $attributes = $event->getAttributes();
                $attributes['data-custom-marker'] = 'custom-marker-value';
                $event->setAttributes($attributes);
            }
        );

        /** @var ListenerProviderInterface&ListenerProvider $listenerProvider */
        $listenerProvider = $this->get(ListenerProvider::class);
        $listenerProvider->addListener(AfterFileListRowPreparedEvent::class, 'after-file-list-row-prepared-event-listener');
        $container->set(EventDispatcherInterface::class, new EventDispatcher($listenerProvider));

        $listHtml = $this->renderListView($this->createFileList());

        self::assertStringContainsString('NEW NAME', $listHtml);
        self::assertStringContainsString('custom-marker-value', $listHtml);
    }

    #[Test]
    public function selectionCheckboxIsLabelledWithResourceName(): void
    {
        $selectableMatcher = new Matcher();
        $selectableMatcher->addMatcher(new ResourceFileTypeMatcher());
        $selectableMatcher->addMatcher(new ResourceFolderTypeMatcher());

        $listHtml = $this->renderListView($this->createFileList(), $selectableMatcher);

        self::assertMatchesRegularExpression(
            '/<input [^>]*type="checkbox"[^>]*value="1:\/textfile\.txt"[^>]*aria-label="textfile\.txt"/',
            $listHtml
        );
    }

    #[Test]
    public function listElementIdIsSetForFilesOnly(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        self::assertNotNull($storage);
        $storage->createFolder('folder-one');
        $file = $storage->getFile('/textfile.txt');

        $listHtml = $this->renderListView($this->createFileList());

        self::assertStringContainsString('id="filelist-element-' . $file->getUid() . '"', $listHtml);
        self::assertStringNotContainsString('id="filelist-element-"', $listHtml);
    }

    #[Test]
    public function deleteButtonUsesErrorSeverityWithoutRecyclerFolder(): void
    {
        $listHtml = $this->renderListView($this->createFileList());

        self::assertSame((string)ContextualFeedbackSeverity::ERROR->value, $this->getDeleteButtonSeverity($listHtml, '1:/textfile.txt'));
    }

    #[Test]
    public function deleteButtonUsesWarningSeverityIfResourceIsMovedToRecyclerFolder(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $storage->createFolder('_recycler_');
        $storage->createFolder('folder-one');

        $listHtml = $this->renderListView($this->createFileList());

        self::assertSame((string)ContextualFeedbackSeverity::WARNING->value, $this->getDeleteButtonSeverity($listHtml, '1:/textfile.txt'));
        self::assertSame((string)ContextualFeedbackSeverity::WARNING->value, $this->getDeleteButtonSeverity($listHtml, '1:/folder-one/'));
        self::assertSame((string)ContextualFeedbackSeverity::ERROR->value, $this->getDeleteButtonSeverity($listHtml, '1:/_recycler_/'));
    }

    #[Test]
    public function moreOptionsAreRenderedInSeparateButtonGroup(): void
    {
        $xpath = $this->createXPath($this->renderListView($this->createFileList()));

        self::assertCount(1, $xpath->query('//div[contains(@class, "btn-group") and contains(@class, "dropdown")]/ul[@popover]'));
        self::assertCount(0, $xpath->query('//div[contains(@class, "btn-group")]//div[contains(@class, "dropdown")]/ul[@popover]'));
    }

    #[Test]
    public function moreOptionsStartWithInfoAndGroupClipboardActions(): void
    {
        self::assertSame(
            ['Info', 'Edit content', 'Replace', 'Rename', '---', 'Copy', 'Cut'],
            $this->getMoreOptions($this->renderListView($this->createFileList()))
        );
    }

    #[Test]
    public function moreOptionsContainNoDividerIfClipboardActionsArePrimaryActions(): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->update(
            'be_users',
            ['TSconfig' => 'options.file_list.primaryActions = view,metadata,translations,delete,copy,cut,paste'],
            ['uid' => 1]
        );
        $this->setUpBackendUser(1);

        self::assertSame(
            ['Info', 'Edit content', 'Replace', 'Rename'],
            $this->getMoreOptions($this->renderListView($this->createFileList()))
        );
    }

    /**
     * @return list<string>
     */
    private function getMoreOptions(string $html): array
    {
        $options = [];
        $xpath = $this->createXPath($html);
        foreach ($xpath->query('//ul[@popover and starts-with(@id, "actions-")]/li') as $item) {
            $options[] = $xpath->evaluate('boolean(hr)', $item) ? '---' : trim($item->textContent);
        }
        return $options;
    }

    private function createXPath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<html><body>' . $html . '</body></html>');
        return new \DOMXPath($document);
    }

    private function getDeleteButtonSeverity(string $html, string $identifier): ?string
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<html><body>' . $html . '</body></html>');
        $buttons = new \DOMXPath($document)->query('//*[@data-filelist-delete-identifier="' . $identifier . '"]');
        self::assertCount(1, $buttons);
        $button = $buttons->item(0);
        self::assertInstanceOf(\DOMElement::class, $button);
        return $button->hasAttribute('data-severity') ? $button->getAttribute('data-severity') : null;
    }

    private function createFileList(): FileList
    {
        $request = new ServerRequest('http://localhost/');
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $request = $request->withAttribute('route', new Route('/module/file/list', ['_identifier' => 'media_management']));
        $fileList = GeneralUtility::makeInstance(FileList::class, $request);
        $fileList->viewMode = ViewMode::LIST;
        return $fileList;
    }

    private function renderListView(FileList $fileList, ?Matcher $selectableMatcher = null): string
    {
        $folder = $this->get(StorageRepository::class)->findByUid(1)->getFolder('/');
        $fileList->start($folder, 1, 'name', SortDirection::ASCENDING);
        if ($selectableMatcher !== null) {
            $fileList->setResourceSelectableMatcher($selectableMatcher);
        }

        $view = new class implements ViewInterface {
            private array $values = [];

            public function assign(string $key, mixed $value): self
            {
                $this->values[$key] = $value;
                return $this;
            }

            public function assignMultiple(array $values): self
            {
                $this->values = array_merge($this->values, $values);
                return $this;
            }

            public function render(string $templateFileName = ''): string
            {
                return (string)($this->values['tableBody'] ?? '');
            }
        };

        return $fileList->render(null, $view);
    }
}
