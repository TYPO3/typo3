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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Element;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Element\LinkElement;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LinkElementTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_groups_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/sys_category_link_preview.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    public static function allowedFileExtensionsAreDisplayedDataProvider(): \Generator
    {
        yield 'all link types allowed' => [
            ['type' => 'link', 'appearance' => ['allowedFileExtensions' => ['bib', 'pdf']]],
        ];
        yield 'file links allowed explicitly' => [
            ['type' => 'link', 'allowedTypes' => ['page', 'file'], 'appearance' => ['allowedFileExtensions' => ['bib', 'pdf']]],
        ];
        yield 'link browser disabled' => [
            ['type' => 'link', 'appearance' => ['enableBrowser' => false, 'allowedFileExtensions' => ['bib', 'pdf']]],
        ];
    }

    #[DataProvider('allowedFileExtensionsAreDisplayedDataProvider')]
    #[Test]
    public function allowedFileExtensionsAreDisplayed(array $config): void
    {
        $html = $this->renderElement($config);

        self::assertStringContainsString('Allowed file extensions', $html);
        self::assertStringContainsString('<span class="badge badge-secondary">bib</span>', $html);
        self::assertStringContainsString('<span class="badge badge-secondary">pdf</span>', $html);
    }

    public static function allowedFileExtensionsAreNotDisplayedDataProvider(): \Generator
    {
        yield 'no restriction' => [
            ['type' => 'link'],
        ];
        yield 'all file extensions allowed' => [
            ['type' => 'link', 'appearance' => ['allowedFileExtensions' => ['*']]],
        ];
        yield 'file links not allowed' => [
            ['type' => 'link', 'allowedTypes' => ['page', 'url'], 'appearance' => ['allowedFileExtensions' => ['bib', 'pdf']]],
        ];
    }

    #[DataProvider('allowedFileExtensionsAreNotDisplayedDataProvider')]
    #[Test]
    public function allowedFileExtensionsAreNotDisplayed(array $config): void
    {
        $html = $this->renderElement($config);

        self::assertStringNotContainsString('Allowed file extensions', $html);
    }

    #[Test]
    public function allowedFileExtensionsAreEncoded(): void
    {
        $html = $this->renderElement(['type' => 'link', 'appearance' => ['allowedFileExtensions' => ['<b>']]]);

        self::assertStringContainsString('<span class="badge badge-secondary">&lt;b&gt;</span>', $html);
    }

    public static function recordLinkIsExplainedDataProvider(): array
    {
        return [
            'record on a page' => [1, 't3://record?identifier=category&uid=1', 'Developers [Category:1]'],
            'record on a page for editor with access to table and page' => [3, 't3://record?identifier=category&uid=1', 'Developers [Category:1]'],
            'record on the root level for editor with access to table' => [3, 't3://record?identifier=category&uid=4', 'Global [Category:4]'],
            'record of table pages' => [3, 't3://record?identifier=subpage&uid=3', 'Team [Page:3]'],
            'version of the current workspace' => [1, 't3://record?identifier=category&uid=5', 'Draft [Category:5]', 1],
            'page version of the current workspace' => [1, 't3://record?identifier=subpage&uid=5', 'Draft [Page:5]', 1],
        ];
    }

    #[DataProvider('recordLinkIsExplainedDataProvider')]
    #[Test]
    public function recordLinkIsExplained(int $backendUserId, string $link, string $expectedExplanation, int $workspaceId = 0): void
    {
        $this->setUpBackendUser($backendUserId)->workspace = $workspaceId;
        $html = $this->renderElement(['type' => 'link'], $link, 3);

        self::assertStringContainsString('value="' . htmlspecialchars($expectedExplanation) . '"', $html);
    }

    public static function recordLinkIsNotExplainedDataProvider(): array
    {
        return [
            'no access to the table' => [4, 't3://record?identifier=category&uid=1', 'Developers'],
            'no access to the page of the record' => [3, 't3://record?identifier=category&uid=2', 'Board'],
            'no access to the linked page itself' => [3, 't3://record?identifier=subpage&uid=4', 'Board'],
            'version of another workspace' => [1, 't3://record?identifier=category&uid=5', 'Draft'],
            'page version of another workspace' => [1, 't3://record?identifier=subpage&uid=5', 'Draft'],
            'record deleted in the current workspace' => [1, 't3://record?identifier=category&uid=6', 'Retired', 1],
            'page deleted in the current workspace' => [1, 't3://record?identifier=subpage&uid=6', 'Archive', 1],
        ];
    }

    #[DataProvider('recordLinkIsNotExplainedDataProvider')]
    #[Test]
    public function recordLinkIsNotExplained(int $backendUserId, string $link, string $title, int $workspaceId = 0): void
    {
        $this->setUpBackendUser($backendUserId)->workspace = $workspaceId;
        $html = $this->renderElement(['type' => 'link'], $link, 3);

        self::assertStringNotContainsString($title, $html);
    }

    private function renderElement(array $config, string $value = '', int $pageId = 0): string
    {
        $node = $this->get(LinkElement::class);
        $node->setData([
            'tableName' => 'tt_content',
            'fieldName' => 'header_link',
            'effectivePid' => $pageId,
            'databaseRow' => [
                'uid' => 1,
                'pid' => 0,
            ],
            'pageTsConfig' => BackendUtility::getPagesTSconfig($pageId),
            'tcaSchemata' => $this->get(TcaSchemaFactory::class),
            'processedTca' => [
                'columns' => [
                    'header_link' => [
                        'config' => $config,
                    ],
                ],
            ],
            'parameterArray' => [
                'itemFormElValue' => $value,
                'itemFormElName' => 'data[tt_content][1][header_link]',
                'fieldConf' => [
                    'label' => 'foo',
                    'config' => $config,
                ],
            ],
        ]);
        return $node->render()['html'];
    }
}
