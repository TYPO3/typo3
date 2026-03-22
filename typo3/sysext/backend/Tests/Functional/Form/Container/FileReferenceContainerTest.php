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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Container;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Form\Container\FileReferenceContainer;
use TYPO3\CMS\Backend\Form\Exception\AccessDeniedException;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseUserPermissionCheck;
use TYPO3\CMS\Backend\Form\InlineStackProcessor;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileReferenceContainerTest extends FunctionalTestCase
{
    private const string DELETE_CONTROL_MARKER = 't3js-editform-delete-inline-record';

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['thumbnails'] = false;
    }

    #[Test]
    public function collapseToggleUsesAttributeSelectorForDottedFlexFormIdentifier(): void
    {
        $this->setUpAdmin();
        $domObjectId = 'data-1-tt_content-13-pi_flexform---data---sDEF---lDEF---settings.image---vDEF';
        $html = $this->renderFileReference($domObjectId);

        self::assertStringContainsString(
            'id="' . $domObjectId . '-sys_file_reference-42_fields"',
            $html
        );
        self::assertStringContainsString(
            'data-bs-target="[id=&quot;' . $domObjectId . '-sys_file_reference-42_fields&quot;]"',
            $html
        );
        self::assertStringNotContainsString('data-bs-target="#', $html);
        self::assertStringNotContainsString('t3js-hidden-record-prefix', $html);
    }

    #[Test]
    public function hiddenFileReferencePrefixesTheCollapseToggleAccessibleName(): void
    {
        $this->setUpAdmin();
        $html = $this->renderFileReference(
            'data-1-tt_content-13-pi_flexform---data---sDEF---lDEF---settings.image---vDEF',
            1,
        );

        self::assertStringContainsString('panel-hidden', $html);
        self::assertMatchesRegularExpression(
            '#<button class="panel-button collapsed"[^>]*>\s*<span class="visually-hidden t3js-hidden-record-prefix">Hidden: </span>#',
            $html,
        );
    }

    #[Test]
    public function visibleFileReferenceHasNoHiddenPrefixOnTheCollapseToggle(): void
    {
        $this->setUpAdmin();
        $html = $this->renderFileReference(
            'data-1-tt_content-13-pi_flexform---data---sDEF---lDEF---settings.image---vDEF',
            0,
        );

        self::assertStringNotContainsString('panel-hidden', $html);
        self::assertStringNotContainsString('t3js-hidden-record-prefix', $html);
    }

    #[Test]
    public function fallbackIconHasNoTitleTooltip(): void
    {
        $this->setUpAdmin();
        $domObjectId = 'data-1-tt_content-13-pi_flexform---data---sDEF---lDEF---settings.image---vDEF';
        $html = $this->renderFileReference($domObjectId);
        $iconContainerId = $domObjectId . '-sys_file_reference-42_iconcontainer';

        self::assertMatchesRegularExpression(
            '#id="' . preg_quote($iconContainerId, '#') . '">\s*<span class="t3js-icon #',
            $html,
        );
    }

    /**
     * A file reference attached to a record on the root level - e.g. an additional file field
     * added to "sys_file_metadata" - has no parent page and thus no page permissions to derive
     * the delete permission from. DataHandler allows the deletion for a table declaring
     * "ignoreRootLevelRestriction", so the control must be rendered for an editor who may
     * modify "sys_file_reference". Without that access it has to stay hidden, and the root
     * level exception must not weaken the regular page based permission check either.
     *
     * The permissions are determined by the form data provider DatabaseUserPermissionCheck,
     * the container only consumes its result.
     */
    #[Test]
    #[DataProvider('deleteControlVisibilityDataProvider')]
    public function deleteControlVisibilityFollowsPermissions(?int $parentPageUid, int $backendUserUid, bool $deleteControlIsRendered): void
    {
        $this->setUpEditor($backendUserUid);

        self::assertSame(
            $deleteControlIsRendered,
            str_contains($this->renderControls($parentPageUid), self::DELETE_CONTROL_MARKER),
            $deleteControlIsRendered ? 'Delete control was not rendered' : 'Delete control was rendered unexpectedly',
        );
    }

    /**
     * @return \Generator<string, array{parentPageUid: int|null, backendUserUid: int, deleteControlIsRendered: bool}>
     */
    public static function deleteControlVisibilityDataProvider(): \Generator
    {
        yield 'root level, editor may modify sys_file_reference' => [
            'parentPageUid' => null,
            'backendUserUid' => 1,
            'deleteControlIsRendered' => true,
        ];
        yield 'root level, editor may not modify sys_file_reference' => [
            'parentPageUid' => null,
            'backendUserUid' => 2,
            'deleteControlIsRendered' => false,
        ];
        yield 'parent page without content edit permission' => [
            'parentPageUid' => 1,
            'backendUserUid' => 1,
            'deleteControlIsRendered' => false,
        ];
        yield 'parent page with content edit permission' => [
            'parentPageUid' => 2,
            'backendUserUid' => 1,
            'deleteControlIsRendered' => true,
        ];
    }

    private function setUpAdmin(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->setUpBackendUser(1);
    }

    private function setUpEditor(int $uid): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer.csv');
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function renderFileReference(string $domObjectId, ?int $hidden = null): string
    {
        $databaseRow = [
            'uid' => 42,
            'pid' => 1,
            'sys_language_uid' => 0,
            'uid_local' => [],
        ];
        $processedTca = ['ctrl' => []];
        if ($hidden !== null) {
            $databaseRow['hidden'] = $hidden;
            $processedTca['ctrl']['enablecolumns'] = ['disabled' => 'hidden'];
        }

        return $this->renderContainer([
            'databaseRow' => $databaseRow,
            'processedTca' => $processedTca,
            'recordTitle' => 'someFile.jpg',
            'parentPageRow' => ['uid' => 1],
            'inlineData' => [],
            'inlineStructure' => $this->get(InlineStackProcessor::class)->getStructureFromString(
                $domObjectId . '-sys_file_reference-42',
                $this->get(TcaSchemaFactory::class)->all()
            ),
            'inlineFirstPid' => 1,
            'inlineParentConfig' => ['inline' => ['first' => 0, 'last' => 0]],
            'inlineTopMostParentTableName' => 'tt_content',
            'inlineTopMostParentUid' => 13,
        ]);
    }

    /**
     * Renders a single, collapsed file reference of a parent record located on $parentPageUid.
     * A NULL $parentPageUid renders a file reference of a parent record on the root level.
     */
    private function renderControls(?int $parentPageUid): string
    {
        $data = [
            'command' => 'edit',
            'tableName' => 'sys_file_reference',
            'tcaSchemata' => $this->get(TcaSchemaFactory::class)->all(),
            'isInlineDefaultLanguageRecordInLocalizedParentContext' => false,
            'vanillaUid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'pid' => (int)$parentPageUid,
                'sys_language_uid' => 0,
                'hidden' => 0,
            ],
            'processedTca' => $this->get(TcaSchemaFactory::class)->get('sys_file_reference')->getRawConfiguration(),
            'parentPageRow' => $parentPageUid === null ? null : BackendUtility::getRecord('pages', $parentPageUid),
            'recordTitle' => 'Test file reference',
            'columnsToProcess' => [],
            'inlineData' => [],
            'inlineStructure' => [],
            'inlineFirstPid' => (int)$parentPageUid,
            'inlineTopMostParentTableName' => 'sys_file_metadata',
            'inlineTopMostParentUid' => 1,
            'inlineParentUid' => 1,
            'inlineParentConfig' => [
                'inline' => [
                    'first' => 1,
                    'last' => 1,
                ],
                'appearance' => [
                    'enabledControls' => [
                        'delete' => true,
                    ],
                ],
            ],
        ];
        try {
            $data = new DatabaseUserPermissionCheck($this->get(EventDispatcherInterface::class))->addData($data);
        } catch (AccessDeniedException) {
            // The file reference is not rendered at all
            return '';
        }
        return $this->renderContainer($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderContainer(array $data): string
    {
        $subject = $this->get(FileReferenceContainer::class);
        $subject->setData($data + [
            'command' => 'edit',
            'tableName' => 'sys_file_reference',
            'tcaSchemata' => $this->get(TcaSchemaFactory::class)->all(),
            'returnUrl' => '',
            'isInlineChildExpanded' => false,
            'isInlineDefaultLanguageRecordInLocalizedParentContext' => false,
            'request' => new ServerRequest()
                ->withAttribute('route', new Route('', []))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE),
        ]);

        return $subject->render()['html'];
    }

    #[Test]
    public function editMetadataLinkCreatesMetadataTranslationOnDemand(): void
    {
        $this->setUpAdmin();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/FileWithDefaultLanguageMetadata.csv');

        $html = $this->renderFileReferenceInLanguage(1);

        self::assertStringContainsString('edit%5Bsys_file_metadata%5D%5B2%5D=edit', $html);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/MetadataTranslationCreatedOnDemand.csv');
    }

    #[Test]
    public function editMetadataLinkPointsToExistingMetadataTranslation(): void
    {
        $this->setUpAdmin();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/FileWithDefaultLanguageMetadata.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/FileWithTranslatedMetadata.csv');

        $html = $this->renderFileReferenceInLanguage(1);

        self::assertStringContainsString('edit%5Bsys_file_metadata%5D%5B2%5D=edit', $html);
        self::assertSame(2, $this->countMetadataRecords());
    }

    #[Test]
    public function editMetadataLinkPointsToDefaultLanguageMetadataRecord(): void
    {
        $this->setUpAdmin();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/FileWithDefaultLanguageMetadata.csv');

        $html = $this->renderFileReferenceInLanguage(0);

        self::assertStringContainsString('edit%5Bsys_file_metadata%5D%5B1%5D=edit', $html);
        self::assertSame(1, $this->countMetadataRecords());
    }

    #[Test]
    public function editMetadataLinkIsNotRenderedWithoutDefaultLanguageMetadataRecord(): void
    {
        $this->setUpAdmin();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileReferenceContainer/FileWithoutMetadata.csv');

        $html = $this->renderFileReferenceInLanguage(1);

        self::assertStringNotContainsString('edit%5Bsys_file_metadata%5D', $html);
        self::assertSame(0, $this->countMetadataRecords());
    }

    private function renderFileReferenceInLanguage(int $languageId): string
    {
        $subject = $this->get(FileReferenceContainer::class);
        $subject->setData([
            'request' => new ServerRequest()
                ->withAttribute('route', new Route('', []))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE),
            'command' => 'edit',
            'tableName' => 'sys_file_reference',
            'vanillaUid' => 1,
            'fieldName' => '',
            'recordTitle' => '',
            'returnUrl' => '',
            'columnsToProcess' => [],
            'databaseRow' => [
                'uid' => 1,
                'pid' => 1,
                'sys_language_uid' => [$languageId],
                'uid_local' => [
                    [
                        'table' => 'sys_file',
                        'uid' => 1,
                        'row' => ['uid' => 1, 'name' => 'foo.txt'],
                    ],
                ],
            ],
            'processedTca' => $GLOBALS['TCA']['sys_file_reference'],
            'tcaSchemata' => $this->get(TcaSchemaFactory::class)->all(),
            'parentPageRow' => ['uid' => 1],
            'inlineData' => [],
            'inlineFirstPid' => 1,
            'inlineStructure' => [
                'stable' => [
                    [
                        'table' => 'tt_content',
                        'uid' => 1,
                        'field' => 'image',
                        'config' => [],
                    ],
                ],
            ],
            'inlineParentConfig' => [
                'inline' => ['first' => 1, 'last' => 1],
                'appearance' => [
                    'enabledControls' => ['info' => true, 'sort' => true, 'edit' => true, 'delete' => true, 'hide' => true],
                ],
            ],
            'inlineTopMostParentTableName' => 'tt_content',
            'inlineTopMostParentUid' => 1,
            'isInlineChildExpanded' => false,
            'isInlineDefaultLanguageRecordInLocalizedParentContext' => false,
        ]);
        return $subject->render()['html'];
    }

    private function countMetadataRecords(): int
    {
        return (int)$this->getConnectionPool()
            ->getConnectionForTable('sys_file_metadata')
            ->count('uid', 'sys_file_metadata', []);
    }
}
