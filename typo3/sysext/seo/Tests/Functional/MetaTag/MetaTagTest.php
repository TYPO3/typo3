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

namespace TYPO3\CMS\Seo\Tests\Functional\MetaTag;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\AbstractTestCase;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Pins the interaction between meta tags set by the page content, meta tags generated
 * from the page record by EXT:seo and meta tags defined via "page.meta" TypoScript.
 *
 * Meta tags are added in this order, and a meta tag that has been set already is not
 * added again by a later source, so the page content wins over the page record, and
 * the page record wins over TypoScript, unless TypoScript uses "replace = 1".
 */
final class MetaTagTest extends AbstractTestCase
{
    protected array $coreExtensionsToLoad = [
        'workspaces',
        'seo',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenarios/pages_with_seo_meta.csv');

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
    }

    public static function ensureMetaDataAreCorrectDataProvider(): array
    {
        return [
            'page record wins over TypoScript for description' => [
                'http://localhost/',
                [
                    'page.meta.description = Description from TypoScript',
                ],
                ['<meta name="description" content="Description from page record">'],
                ['<meta name="description" content="Description from TypoScript">'],
            ],
            'TypoScript with replace wins over page record for description' => [
                'http://localhost/',
                [
                    'page.meta.description = Description from TypoScript',
                    'page.meta.description.replace = 1',
                ],
                ['<meta name="description" content="Description from TypoScript">'],
                ['<meta name="description" content="Description from page record">'],
            ],
            'page record wins over TypoScript for og:title' => [
                'http://localhost/',
                [
                    'page.meta.og:title = OG title from TypoScript',
                ],
                ['<meta property="og:title" content="OG title from page record">'],
                ['<meta property="og:title" content="OG title from TypoScript">'],
            ],
            'TypoScript with replace wins over page record for og:title' => [
                'http://localhost/',
                [
                    'page.meta.og:title = OG title from TypoScript',
                    'page.meta.og:title.replace = 1',
                ],
                ['<meta property="og:title" content="OG title from TypoScript">'],
                ['<meta property="og:title" content="OG title from page record">'],
            ],
            'page record wins over TypoScript for twitter:card' => [
                'http://localhost/',
                [
                    'page.meta.twitter:card = summary_large_image',
                ],
                ['<meta name="twitter:card" content="summary">'],
                ['<meta name="twitter:card" content="summary_large_image">'],
            ],
            'TypoScript with replace wins over page record for twitter:card' => [
                'http://localhost/',
                [
                    'page.meta.twitter:card = summary_large_image',
                    'page.meta.twitter:card.replace = 1',
                ],
                ['<meta name="twitter:card" content="summary_large_image">'],
                ['<meta name="twitter:card" content="summary">'],
            ],
            'TypoScript with replace but empty value keeps the page record value' => [
                'http://localhost/',
                [
                    'page.meta.description =',
                    'page.meta.description.replace = 1',
                ],
                ['<meta name="description" content="Description from page record">'],
                [],
            ],
            'TypoScript is used if the page record field is empty' => [
                'http://localhost/page-without-seo-fields',
                [
                    'page.meta.description = Description from TypoScript',
                ],
                ['<meta name="description" content="Description from TypoScript">'],
                [],
            ],
            'TypoScript stdWrap is used if the page record field is empty' => [
                'http://localhost/page-without-seo-fields',
                [
                    'page.meta.og:title.data = levelfield:-1, og_title, slide',
                ],
                ['<meta property="og:title" content="OG title from page record">'],
                [],
            ],
            'content wins over TypoScript for og:image' => [
                'http://localhost/page-without-seo-fields',
                [
                    'page.10 = FLUIDTEMPLATE',
                    'page.10.template = TEXT',
                    'page.10.template.value = <f:page.meta property="og:image" replace="1">https://example.com/content.png</f:page.meta>',
                    'page.meta.og:image = https://example.com/typoscript.png',
                ],
                ['<meta property="og:image" content="https://example.com/content.png">'],
                ['https://example.com/typoscript.png'],
            ],
            'content wins over TypoScript for a generic meta tag' => [
                'http://localhost/page-without-seo-fields',
                [
                    'page.10 = FLUIDTEMPLATE',
                    'page.10.template = TEXT',
                    'page.10.template.value = <f:page.meta property="title">Title from content</f:page.meta>',
                    'page.meta.title = Title from TypoScript',
                ],
                ['<meta name="title" content="Title from content">'],
                ['<meta name="title" content="Title from TypoScript">'],
            ],
            'TypoScript with replace wins over content for a generic meta tag' => [
                'http://localhost/page-without-seo-fields',
                [
                    'page.10 = FLUIDTEMPLATE',
                    'page.10.template = TEXT',
                    'page.10.template.value = <f:page.meta property="title">Title from content</f:page.meta>',
                    'page.meta.title = Title from TypoScript',
                    'page.meta.title.replace = 1',
                ],
                ['<meta name="title" content="Title from TypoScript">'],
                ['<meta name="title" content="Title from content">'],
            ],
        ];
    }

    #[Test]
    public function ogImageOfContentWinsOverOgImageOfPageRecord(): void
    {
        $this->addOgImageToPageRecord();
        $this->setUpFrontendRootPage(1, [], ['config' => implode(LF, [
            'page = PAGE',
            'page.10 = FLUIDTEMPLATE',
            'page.10.template = TEXT',
            'page.10.template.value = <f:page.meta property="og:image" replace="1">https://example.com/content.png</f:page.meta>',
        ])]);

        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));
        $body = (string)$response->getBody();

        self::assertStringContainsString('<meta property="og:image" content="https://example.com/content.png">', $body);
        self::assertStringNotContainsString('og-image-of-page-record.png', $body);
    }

    #[Test]
    public function ogImageOfPageRecordIsRenderedWithoutContent(): void
    {
        $this->addOgImageToPageRecord();
        $this->setUpFrontendRootPage(1, [], ['config' => 'page = PAGE']);

        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));

        self::assertStringContainsString('og-image-of-page-record.png', (string)$response->getBody());
    }

    #[DataProvider('ensureMetaDataAreCorrectDataProvider')]
    #[Test]
    public function ensureMetaDataAreCorrect(string $url, array $typoScriptSetup, array $expectedMetaTags, array $notExpectedMetaTags): void
    {
        $this->setUpFrontendRootPage(1, [], ['config' => implode(LF, array_merge(['page = PAGE'], $typoScriptSetup))]);

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($url)
        );
        $body = (string)$response->getBody();

        foreach ($expectedMetaTags as $expectedMetaTag) {
            self::assertStringContainsString($expectedMetaTag, $body);
        }
        foreach ($notExpectedMetaTags as $notExpectedMetaTag) {
            self::assertStringNotContainsString($notExpectedMetaTag, $body);
        }
    }

    private function addOgImageToPageRecord(): void
    {
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $folder = $storage->getRootLevelFolder();
        $folder->getFile('og-image-of-page-record.png')?->delete();
        $file = $storage->createFile('og-image-of-page-record.png', $folder);
        $imagePath = $this->instancePath . '/typo3temp/var/transient/og-image-of-page-record.png';
        imagepng(imagecreatetruecolor(1200, 630), $imagePath);
        $file->setContents((string)file_get_contents($imagePath));
        unlink($imagePath);
        $connectionPool = $this->get(ConnectionPool::class);
        $connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'pid' => 1,
            'uid_local' => $file->getUid(),
            'uid_foreign' => 1,
            'tablenames' => 'pages',
            'fieldname' => 'og_image',
        ]);
        $connectionPool->getConnectionForTable('pages')->update('pages', ['og_image' => 1], ['uid' => 1]);
    }
}
