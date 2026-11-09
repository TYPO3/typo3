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
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LinkElementTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_core.csv');
        $GLOBALS['BE_USER'] = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $GLOBALS['BE_USER']->setBeUserByUid(1);
        $GLOBALS['BE_USER']->initializeUserSessionManager();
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

    private function renderElement(array $config): string
    {
        $node = $this->get(LinkElement::class);
        $node->setData([
            'tableName' => 'tt_content',
            'fieldName' => 'header_link',
            'effectivePid' => 0,
            'databaseRow' => [
                'uid' => 1,
                'pid' => 0,
            ],
            'pageTsConfig' => [],
            'processedTca' => [
                'columns' => [
                    'header_link' => [
                        'config' => $config,
                    ],
                ],
            ],
            'parameterArray' => [
                'itemFormElValue' => '',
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
