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

namespace TYPO3\CMS\Frontend\Tests\Functional\ContentObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Platform\PlatformHelper;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Versioning\VersionState;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContentObjectRendererDatabaseTest extends FunctionalTestCase
{
    protected array $pathsToProvideInTestInstance = ['typo3/sysext/frontend/Tests/Functional/Fixtures/Images' => 'fileadmin/user_upload'];
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_system_resources',
    ];

    private function getPreparedRequest(): ServerRequestInterface
    {
        $request = new ServerRequest('http://example.com/en/', 'GET', null, [], ['HTTP_HOST' => 'example.com', 'REQUEST_URI' => '/en/']);
        return $request->withQueryParams(['id' => 1])->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    #[Test]
    public function stdWrap_numRows(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $conf = [
            'numRows.' => [
                'table' => 'pages',
            ],
        ];
        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $request = new ServerRequest()->withAttribute('frontend.page.information', $pageInformation);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($request);
        self::assertSame(2, $subject->stdWrap_numRows('unused', $conf));
    }

    public static function getQueryDataProvider(): array
    {
        return [
            'testing empty conf' => [
                'tt_content',
                [],
                '*',
            ],
            'testing #17284: adding uid/pid for workspaces' => [
                'tt_content',
                [
                    'selectFields' => 'header,bodytext',
                ],
                'header,bodytext, [tt_content].[uid] AS [uid], [tt_content].[pid] AS [pid], [tt_content].[t3ver_state] AS [t3ver_state]',
            ],
            'testing #17284: no need to add' => [
                'tt_content',
                [
                    'selectFields' => 'tt_content.*',
                ],
                'tt_content.*',
            ],
            'testing #17284: no need to add #2' => [
                'tt_content',
                [
                    'selectFields' => '*',
                ],
                '*',
            ],
            'testing #29783: joined tables, prefix tablename' => [
                'tt_content',
                [
                    'selectFields' => 'tt_content.header,be_users.username',
                    'join' => 'be_users ON tt_content.cruser_id = be_users.uid',
                ],
                'tt_content.header,be_users.username, [tt_content].[uid] AS [uid], [tt_content].[pid] AS [pid], [tt_content].[t3ver_state] AS [t3ver_state]',
            ],
            'testing #34152: single count(*), add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'count(*)',
                ],
                'count(*)',
            ],
            'testing #34152: single max(crdate), add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'max(crdate)',
                ],
                'max(crdate)',
            ],
            'testing #34152: single min(crdate), add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'min(crdate)',
                ],
                'min(crdate)',
            ],
            'testing #34152: single sum(is_siteroot), add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'sum(is_siteroot)',
                ],
                'sum(is_siteroot)',
            ],
            'testing #34152: single avg(crdate), add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'avg(crdate)',
                ],
                'avg(crdate)',
            ],
            'single distinct, add nothing' => [
                'tt_content',
                [
                    'selectFields' => 'DISTINCT crdate',
                ],
                'DISTINCT crdate',
            ],
            'testing #96321: pidInList=root does not raise PHP 8 warning' => [
                'tt_content',
                [
                    'selectFields' => '*',
                    'recursive' => '5',
                    'pidInList' => 'root',
                ],
                '*',
            ],
        ];
    }

    #[DataProvider('getQueryDataProvider')]
    #[Test]
    public function getQuery(string $table, array $conf, string $expected): void
    {
        $backedupTca = $GLOBALS['TCA'];
        $tca = [
            'pages' => [
                'ctrl' => [
                    'enablecolumns' => [
                        'disabled' => 'hidden',
                    ],
                ],
                'columns' => [
                    'hidden' => [
                        'config' => [
                            'type' => 'check',
                        ],
                    ],
                ],
            ],
            'tt_content' => [
                'ctrl' => [
                    'enablecolumns' => [
                        'disabled' => 'hidden',
                    ],
                    'versioningWS' => true,
                ],
                'columns' => [
                    'hidden' => [
                        'config' => [
                            'type' => 'check',
                        ],
                    ],
                ],
            ],
        ];
        $tcaSchemaFactory = $this->get(TcaSchemaFactory::class);
        $tcaSchemaFactory->load($tca, true);

        $pageInformation = new PageInformation();
        $pageInformation->setId(0);
        $pageInformation->setContentFromPid(0);
        $request = $this->getPreparedRequest();
        $request = $request->withAttribute('frontend.page.information', $pageInformation);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($request);

        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $result = $subject->getQuery($connection, $table, $conf);

        $databasePlatform = $connection->getDatabasePlatform();
        $identifierQuoteCharacter = new PlatformHelper()->getIdentifierQuoteCharacter($databasePlatform);
        // strip select * from part between SELECT and FROM
        $selectValue = preg_replace('/SELECT (.*) FROM.*/', '$1', $result);
        // Replace the TYPO3 quote character with the actual quote character for the DBMS
        $quoteChar = $identifierQuoteCharacter;
        $expected = str_replace(['[', ']'], [$quoteChar, $quoteChar], $expected);
        self::assertEquals($expected, $selectValue);
        $tcaSchemaFactory->load($backedupTca, true);
    }

    #[Test]
    public function totalLimitUsesJoinedTableInCountQuery(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Page']);
        foreach ([10, 20] as $uid) {
            $connection->insert('tt_content', ['uid' => $uid, 'pid' => 1, 'header' => (string)$uid]);
        }

        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.page.information', $pageInformation));

        $configuration = [
            'pidInList' => '1',
            'selectFields' => 'tt_content.uid',
            'join' => 'pages ON pages.uid = tt_content.pid',
            'where' => 'pages.uid = 1',
            'orderBy' => 'tt_content.uid',
        ];

        $rows = $subject->exec_getQuery('tt_content', $configuration + ['max' => 'total - 1'])->fetchAllAssociative();
        self::assertSame([10], array_map(intval(...), array_column($rows, 'uid')));

        $rows = $subject->exec_getQuery('tt_content', $configuration + ['begin' => 'total - 1'])->fetchAllAssociative();
        self::assertSame([20], array_map(intval(...), array_column($rows, 'uid')));
    }

    public static function getRecordsRespectsUidInListOrderDataProvider(): array
    {
        return [
            'preserves uidInList order before applying limit' => [
                [],
                [30, 10],
            ],
            'explicit orderBy takes precedence' => [
                ['orderBy' => 'uid DESC'],
                [30, 20],
            ],
            'first occurrence of duplicate uid defines order' => [
                ['uidInList' => '20,30,20,10', 'max' => '3'],
                [20, 30, 10],
            ],
        ];
    }

    #[DataProvider('getRecordsRespectsUidInListOrderDataProvider')]
    #[Test]
    public function getRecordsRespectsUidInListOrder(array $configuration, array $expectedUids): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        foreach ([10, 20, 30] as $uid) {
            $connection->insert('tt_content', ['uid' => $uid, 'pid' => 1, 'header' => (string)$uid]);
        }

        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.page.information', $pageInformation));

        $records = $subject->getRecords('tt_content', array_replace([
            'uidInList' => '30,10,20',
            'pidInList' => '1',
            'max' => '2',
        ], $configuration));

        self::assertSame($expectedUids, array_column($records, 'uid'));
    }

    #[Test]
    public function execGetQueryUidInListOrderConsidersMovePointersInWorkspace(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $connection->insert('tt_content', ['uid' => 10, 'pid' => 1, 'header' => '10']);
        $connection->insert('tt_content', ['uid' => 20, 'pid' => 1, 'header' => '20']);
        $connection->insert('tt_content', ['uid' => 30, 'pid' => 2, 'header' => '30']);
        // Record 30 moved to page 1 in workspace 1
        $connection->insert('tt_content', ['uid' => 31, 'pid' => 1, 'header' => '30', 't3ver_oid' => 30, 't3ver_wsid' => 1, 't3ver_state' => VersionState::MOVE_POINTER->value]);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));

        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.page.information', $pageInformation));

        $rows = $subject->exec_getQuery('tt_content', [
            'uidInList' => '30,10,20',
            'pidInList' => '1',
        ])->fetchAllAssociative();

        self::assertSame([31, 10, 20], array_column($rows, 'uid'));
    }

    public static function execGetQueryUidInListOrderIsNotAppliedToAggregatesDataProvider(): array
    {
        return [
            'count' => [
                ['selectFields' => 'count(*) AS counted'],
                [['counted' => 3]],
            ],
            'distinct' => [
                ['selectFields' => 'DISTINCT pid'],
                [['pid' => 1]],
            ],
            'groupBy' => [
                ['selectFields' => 'pid, count(*) AS counted', 'groupBy' => 'pid'],
                [['pid' => 1, 'counted' => 3]],
            ],
        ];
    }

    #[DataProvider('execGetQueryUidInListOrderIsNotAppliedToAggregatesDataProvider')]
    #[Test]
    public function execGetQueryUidInListOrderIsNotAppliedToAggregates(array $configuration, array $expectedRows): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        foreach ([10, 20, 30] as $uid) {
            $connection->insert('tt_content', ['uid' => $uid, 'pid' => 1, 'header' => (string)$uid]);
        }

        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.page.information', $pageInformation));

        $configuration = array_replace([
            'uidInList' => '30,10,20',
            'pidInList' => '1',
        ], $configuration);

        self::assertStringNotContainsString('ORDER BY', $subject->getQuery($connection, 'tt_content', $configuration));
        $rows = $subject->exec_getQuery('tt_content', $configuration)->fetchAllAssociative();
        // Database drivers return integer columns either as int or string
        self::assertSame($expectedRows, array_map(static fn(array $row): array => array_map(intval(...), $row), $rows));
    }

    #[Test]
    public function getQueryUidInListOrderIsNotAppliedWithGroupBy(): void
    {
        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $pageInformation->setContentFromPid(1);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.page.information', $pageInformation));

        $query = $subject->getQuery($this->get(ConnectionPool::class)->getConnectionForTable('tt_content'), 'tt_content', [
            'uidInList' => '30,10,20',
            'pidInList' => '1',
            'selectFields' => 'pid',
            'groupBy' => 'pid',
        ]);

        self::assertStringNotContainsString('ORDER BY', $query);
    }

    #[Test]
    public function searchWhereWithTooShortSearchWordWillReturnValidWhereStatement(): void
    {
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());
        $subject->start([], 'tt_content');

        $expected = '';
        $actual = $subject->searchWhere('ab', 'header,bodytext', 'tt_content');
        self::assertEquals($expected, $actual);
    }

    public static function imageLinkWrapWrapsTheContentAsConfiguredDataProvider(): iterable
    {
        $width = 900;
        $height = 600;
        $processingWidth = $width . 'm';
        $processingHeight = $height . 'm';
        $defaultConfiguration = [
            'wrap' => '<a href="javascript:close();"> | </a>',
            'width' => $processingWidth,
            'height' => $processingHeight,
            'JSwindow' => '1',
            'JSwindow.' => [
                'newWindow' => '0',
            ],
            'crop.' => [
                'data' => 'file:current:crop',
            ],
            'linkParams.' => [
                'ATagParams.' => [
                    'dataWrap' => 'class="lightbox" rel="lightbox[{field:uid}]"',
                ],
            ],
            'enable' => true,
        ];
        $imageTag = '<img class="image-embed-item" src="/fileadmin/_processed_/team-t3board10-processed.jpg" width="500" height="300" loading="lazy" alt="" />';
        $windowFeatures = 'width=' . $width . ',height=' . $height . ',status=0,menubar=0';

        $configurationEnableFalse = $defaultConfiguration;
        $configurationEnableFalse['enable'] = false;
        yield 'enable => false configuration returns image tag as is.' => [
            'content' => $imageTag,
            'configuration' => $configurationEnableFalse,
            'expected' => [$imageTag => true],
        ];

        yield 'image is wrapped with link tag.' => [
            'content' => $imageTag,
            'configuration' => $defaultConfiguration,
            'expected' => [
                '<a href="index.php?eID=tx_cms_showpic&amp;file=1' => true,
                $imageTag . '</a>' => true,
                'data-window-features="' . $windowFeatures => true,
                'data-window-target="thePicture"' => true,
                ' target="thePicture' => true,
            ],
        ];

        $paramsConfiguration = $defaultConfiguration;
        $windowFeaturesOverrides = 'width=420,status=1,menubar=1,foo=bar';
        $windowFeaturesOverriddenExpected = 'width=420,height=' . $height . ',status=1,menubar=1,foo=bar';
        $paramsConfiguration['JSwindow.']['params'] = $windowFeaturesOverrides;
        yield 'JSWindow.params overrides windowParams' => [
            'content' => $imageTag,
            'configuration' => $paramsConfiguration,
            'expected' => [
                'data-window-features="' . $windowFeaturesOverriddenExpected => true,
            ],
        ];

        $newWindowConfiguration = $defaultConfiguration;
        $newWindowConfiguration['JSwindow.']['newWindow'] = '1';
        yield 'data-window-target is not "thePicture" if newWindow = 1 but an md5 hash of the url.' => [
            'content' => $imageTag,
            'configuration' => $newWindowConfiguration,
            'expected' => [
                'data-window-target="thePicture' => false,
            ],
        ];

        $newWindowConfiguration = $defaultConfiguration;
        $newWindowConfiguration['JSwindow.']['expand'] = '20,40';
        $windowFeaturesExpand = 'width=' . ($width + 20) . ',height=' . ($height + 40) . ',status=0,menubar=0';
        yield 'expand increases the window size by its value' => [
            'content' => $imageTag,
            'configuration' => $newWindowConfiguration,
            'expected' => [
                'data-window-features="' . $windowFeaturesExpand => true,
            ],
        ];

        $directImageLinkConfiguration = $defaultConfiguration;
        $directImageLinkConfiguration['directImageLink'] = '1';
        yield 'Direct image link does not use eID and links directly to the image.' => [
            'content' => $imageTag,
            'configuration' => $directImageLinkConfiguration,
            'expected' => [
                'index.php?eID=tx_cms_showpic&amp;file=1' => false,
                '<a href="fileadmin/_processed_' => true,
                'data-window-url="fileadmin/_processed_' => true,
            ],
        ];

        // @todo Error: Object of class TYPO3\CMS\Core\Resource\FileReference could not be converted to string
        //        $altUrlConfiguration = $defaultConfiguration;
        //        $altUrlConfiguration['JSwindow.']['altUrl'] = '/alternative-url';
        //        yield 'JSwindow.altUrl forces an alternative url.' => [
        //            'content' => $imageTag,
        //            'configuration' => $altUrlConfiguration,
        //            'expected' => [
        //                '<a href="/alternative-url' => true,
        //                'data-window-url="/alternative-url' => true,
        //            ],
        //        ];

        $altUrlConfigurationNoDefault = $defaultConfiguration;
        $altUrlConfigurationNoDefault['JSwindow.']['altUrl'] = '/alternative-url';
        $altUrlConfigurationNoDefault['JSwindow.']['altUrl_noDefaultParams'] = '1';
        yield 'JSwindow.altUrl_noDefaultParams removes the default ?file= params' => [
            'content' => $imageTag,
            'configuration' => $altUrlConfigurationNoDefault,
            'expected' => [
                '<a href="/alternative-url' => true,
                'data-window-url="/alternative-url' => true,
                'data-window-url="/alternative-url?file=' => false,
            ],
        ];

        $targetConfiguration = $defaultConfiguration;
        $targetConfiguration['target'] = 'myTarget';
        yield 'Setting target overrides the default target "thePicture.' => [
            'content' => $imageTag,
            'configuration' => $targetConfiguration,
            'expected' => [
                ' target="myTarget"' => true,
                'data-window-target="thePicture"' => true,
            ],
        ];

        $parameters = [
            'sample' => '1',
            'width' => $processingWidth,
            'height' => $processingHeight,
            'effects' => 'gamma=1.3 | flip | rotate=180',
            'bodyTag' => '<body style="margin:0; background:#fff;">',
            'title' => 'My Title',
            'wrap' => '<div class="my-wrap">|</div>',
            'crop' => '{"x":0,"y":0,"width":1024,"height":683}',
        ];
        $parameterConfiguration = array_replace($defaultConfiguration, $parameters);
        $expectedParameters = $parameters;
        $expectedParameters['sample'] = 1;
        yield 'Setting one of [width, height, effects, bodyTag, title, wrap, crop, sample] will add them to the parameter list.' => [
            'content' => $imageTag,
            'configuration' => $parameterConfiguration,
            'expected' => [],
            'expectedParams' => $expectedParameters,
        ];

        $stdWrapConfiguration = $defaultConfiguration;
        $stdWrapConfiguration['stdWrap.'] = [
            'append' => 'TEXT',
            'append.' => [
                'value' => 'appendedString',
            ],
        ];
        yield 'stdWrap is called upon the whole content.' => [
            'content' => $imageTag,
            'configuration' => $stdWrapConfiguration,
            'expected' => [
                'appendedString' => true,
            ],
        ];
    }

    #[DataProvider('imageLinkWrapWrapsTheContentAsConfiguredDataProvider')]
    #[Test]
    public function imageLinkWrapWrapsTheContentAsConfigured(string $content, array $configuration, array $expected, array $expectedParams = []): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/FileReferences.csv');
        $fileReferenceData = [
            'uid' => 1,
            'uid_local' => 1,
            'crop' => '{"default":{"cropArea":{"x":0,"y":0,"width":1,"height":1},"selectedRatio":"NaN","focusArea":null}}',
        ];
        $fileReference = new FileReference($fileReferenceData);
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setCurrentFile($fileReference);
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray([]);
        $request = $this->getPreparedRequest()->withAttribute('frontend.typoscript', $typoScript);
        $subject->setRequest($request);
        $result = $subject->imageLinkWrap($content, $fileReference, $configuration);

        foreach ($expected as $expectedString => $shouldContain) {
            if ($shouldContain) {
                self::assertStringContainsString($expectedString, $result);
            } else {
                self::assertStringNotContainsString($expectedString, $result);
            }
        }

        if ($expectedParams !== []) {
            preg_match('@href="(.*)"@U', $result, $matches);
            self::assertArrayHasKey(1, $matches);
            $url = parse_url(html_entity_decode($matches[1]));
            parse_str($url['query'], $queryResult);
            $base64_string = implode('', $queryResult['parameters']);
            $base64_decoded = base64_decode($base64_string);
            $jsonDecodedArray = json_decode($base64_decoded, true);
            self::assertSame($expectedParams, $jsonDecodedArray);
        }
    }

    #[Test]
    public function getImgResourceRespectsFileReferenceObjectCropData(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/FileReferences.csv');
        $fileReferenceData = [
            'uid' => 1,
            'uid_local' => 1,
            'crop' => '{"default":{"cropArea":{"x":0,"y":0,"width":0.5,"height":0.5},"selectedRatio":"NaN","focusArea":null}}',
        ];
        $fileReference = new FileReference($fileReferenceData);

        $subject = $this->get(ContentObjectRenderer::class);
        $result = $subject->getImgResource($fileReference, []);

        $expectedWidth = 512;
        $expectedHeight = 342;

        self::assertEquals($expectedWidth, $result->getWidth());
        self::assertEquals($expectedHeight, $result->getHeight());
    }

    #[Test]
    public function getImgResourceProcessesASystemResourceImage(): void
    {
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());

        // A crop, rather than a plain width/height scale, is required to force an SVG
        // to actually be re-rendered - a scale-only SVG is reported at the requested
        // dimensions but otherwise uses the untouched original, the same as for FAL.
        // The offset must be non-zero: with only "crop" and no separate width/height,
        // fromCropScaleValues() treats a crop area that exactly covers "the whole
        // incoming image" (which, in that case, is defined as the crop area's own
        // dimensions) as no crop at all - existing, correct behaviour this test must
        // respect, not trigger by accident.
        $result = $subject->getImgResource('EXT:test_system_resources/Resources/Public/Icons/Extension.svg', [
            'crop' => '{"default":{"cropArea":{"x":0.25,"y":0.25,"width":0.5,"height":0.5},"selectedRatio":"NaN","focusArea":null}}',
        ]);

        self::assertNotNull($result);
        self::assertSame(32, $result->getWidth());
        self::assertSame(32, $result->getHeight());
        self::assertNotNull($result->getPublicUrl());
        self::assertStringContainsString('typo3temp/assets/images/system/', (string)$result->getPublicUrl());
    }

    #[Test]
    public function getImgResourceReusesThePublishedOriginalWhenNoProcessingIsNeeded(): void
    {
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());

        $result = $subject->getImgResource('EXT:test_system_resources/Resources/Public/Icons/Extension.svg', []);

        self::assertNotNull($result);
        self::assertSame(64, $result->getWidth());
        self::assertSame(64, $result->getHeight());
        self::assertNotNull($result->getPublicUrl());
        self::assertStringNotContainsString('typo3temp/assets/images/system/', (string)$result->getPublicUrl());
    }

    #[Test]
    public function getImgResourceProcessesAPublicFileOutsideOfAllFileStoragesAsSystemResource(): void
    {
        $directory = Environment::getPublicPath() . '/typo3temp/assets/outside-storages';
        @mkdir($directory, 0777, true);
        copy(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/Extensions/test_system_resources/Resources/Public/Images/typo3-logo.png', $directory . '/typo3-logo.png');
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());

        $result = $subject->getImgResource('typo3temp/assets/outside-storages/typo3-logo.png', ['width' => 119]);

        self::assertNotNull($result);
        self::assertSame(119, $result->getWidth());
        self::assertSame(50, $result->getHeight());
        self::assertStringContainsString('typo3temp/assets/images/system/', (string)$result->getPublicUrl());
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('sys_file')->count('*', 'sys_file', []));
    }

    #[Test]
    public function imageLinkWrapLinksAPublicFileOutsideOfAllFileStoragesByItsResourceIdentifier(): void
    {
        $directory = Environment::getPublicPath() . '/typo3temp/assets/outside-storages';
        @mkdir($directory, 0777, true);
        copy(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/Extensions/test_system_resources/Resources/Public/Images/typo3-logo.png', $directory . '/typo3-logo.png');
        $subject = $this->get(ContentObjectRenderer::class);
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray([]);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.typoscript', $typoScript));

        $result = $subject->imageLinkWrap('<img src="typo3-logo.png" />', 'typo3temp/assets/outside-storages/typo3-logo.png', ['enable' => 1]);

        self::assertStringContainsString('eID=tx_cms_showpic&amp;file=PKG%3A', $result);
        self::assertStringContainsString('<img src="typo3-logo.png" />', $result);
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('sys_file')->count('*', 'sys_file', []));
    }

    #[Test]
    public function getImgResourceReturnsNullForAPrivateSystemResource(): void
    {
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());

        self::assertNull($subject->getImgResource('EXT:test_system_resources/Resources/Private/Icons/Extension.svg', []));
    }

    public static function getImgResourceAppliesASystemResourceAsMaskDataProvider(): iterable
    {
        yield 'FAL image' => ['1', 200, 133];
        yield 'system resource' => ['EXT:test_system_resources/Resources/Public/Images/typo3-logo.png', 119, 50];
    }

    #[DataProvider('getImgResourceAppliesASystemResourceAsMaskDataProvider')]
    #[Test]
    public function getImgResourceAppliesASystemResourceAsMask(string $file, int $expectedWidth, int $expectedHeight): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/FileReferences.csv');
        $subject = $this->get(ContentObjectRenderer::class);
        $subject->setRequest($this->getPreparedRequest());

        $result = $subject->getImgResource($file, [
            'width' => (string)$expectedWidth,
            'm.' => [
                'mask' => 'EXT:test_system_resources/Resources/Public/Images/typo3-logo.png',
                'bgImg' => 'EXT:test_system_resources/Resources/Public/Images/typo3-logo.png',
            ],
        ]);

        self::assertNotNull($result);
        self::assertSame($expectedWidth, $result->getWidth());
        self::assertSame($expectedHeight, $result->getHeight());
        self::assertNotSame($subject->getImgResource($file, ['width' => (string)$expectedWidth])->getPublicUrl(), $result->getPublicUrl());
        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable('sys_file')->count('*', 'sys_file', []));
    }

    #[Test]
    public function imageLinkWrapOfASystemResourceImageLinksToShowpicWithoutIndexingIt(): void
    {
        $subject = $this->get(ContentObjectRenderer::class);
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray([]);
        $subject->setRequest($this->getPreparedRequest()->withAttribute('frontend.typoscript', $typoScript));

        $result = $subject->cObjGetSingle('IMAGE', [
            'file' => 'EXT:test_system_resources/Resources/Public/Images/typo3-logo.png',
            'imageLinkWrap' => '1',
            'imageLinkWrap.' => [
                'enable' => '1',
                'width' => '119',
                'JSwindow' => '1',
            ],
        ]);

        self::assertStringContainsString(
            'href="index.php?eID=tx_cms_showpic&amp;file=' . rawurlencode('PKG:typo3tests/test-system-resources:Resources/Public/Images/typo3-logo.png') . '&amp;md5=',
            $result
        );
        self::assertStringContainsString('data-window-features="width=119,height=50,', $result);
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('sys_file')->count('*', 'sys_file', []));
    }

    #[Test]
    public function getDataWithTypeDbReturnsRequestedColumn(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/GetDataDb.csv');
        $subject = $this->get(ContentObjectRenderer::class);
        self::assertSame('someHeader', $subject->getData('db:tt_content:106:header', []));
    }

    public static function getDataWithTypeDbReturnsEmptyStringOnInvalidIdentifiersDataProvider(): array
    {
        return [
            'identifier with missing table, uid and column' => [
                'identifier' => 'db',
            ],
            'identifier with empty table, missing uid and column' => [
                'identifier' => 'db:',
            ],
            'identifier with missing table and column' => [
                'identifier' => 'db:tt_content',
            ],
            'identifier with empty table and missing uid and column' => [
                'identifier' => 'db:tt_content:',
            ],
        ];
    }

    #[DataProvider('getDataWithTypeDbReturnsEmptyStringOnInvalidIdentifiersDataProvider')]
    #[Test]
    public function getDataWithTypeDbReturnsEmptyStringOnInvalidIdentifiers(string $identifier): void
    {
        self::assertSame('', $this->get(ContentObjectRenderer::class)->getData($identifier, []));
    }

    public static function getDataWithTypeDbReturnsEmptyStringOnUnusableColumnDataProvider(): array
    {
        return [
            'identifier with missing column' => [
                'identifier' => 'db:tt_content:106',
            ],
            'identifier with empty column' => [
                'identifier' => 'db:tt_content:106:',
            ],
            'identifier with not existing column' => [
                'identifier' => 'db:tt_content:106:not_existing_column',
            ],
        ];
    }

    #[DataProvider('getDataWithTypeDbReturnsEmptyStringOnUnusableColumnDataProvider')]
    #[Test]
    public function getDataWithTypeDbReturnsEmptyStringOnUnusableColumn(string $identifier): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/GetDataDb.csv');
        $subject = $this->get(ContentObjectRenderer::class);
        self::assertSame('', $subject->getData($identifier, []));
    }
}
