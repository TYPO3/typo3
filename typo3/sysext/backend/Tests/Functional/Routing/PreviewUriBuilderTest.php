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

namespace TYPO3\CMS\Backend\Tests\Functional\Routing;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Routing\Event\BeforePagePreviewUriGeneratedEvent;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\DateTimeFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Versioning\VersionState;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PreviewUriBuilderTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_preview.csv');
        $GLOBALS['TCA']['tx_custom_table'] = [
            'ctrl' => [
                'languageField' => 'sys_language_uid',
                'transOrigPointerField' => 'l10n_parent',
            ],
            'columns' => [
                'sys_language_uid' => ['config' => ['type' => 'language']],
                'l10n_parent' => ['config' => ['type' => 'select', 'renderType' => 'selectSingle', 'items' => []]],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    #[Test]
    public function attributesContainAlternativeUri(): void
    {
        $eventDispatcher = new class implements EventDispatcherInterface {
            public function dispatch(object $event)
            {
                if ($event instanceof BeforePagePreviewUriGeneratedEvent) {
                    $alternativeUri = 'https://typo3.org/about/typo3-the-cms/the-history-of-typo3/#section';
                    $event->setPreviewUri(new Uri($alternativeUri));
                }
                return $event;
            }
        };
        GeneralUtility::addInstance(EventDispatcherInterface::class, $eventDispatcher);
        $subject = PreviewUriBuilder::create(0)->withModuleLoading(false);
        $attributes = $subject->buildDispatcherAttributes([PreviewUriBuilder::OPTION_SWITCH_FOCUS => false]);

        self::assertSame(
            [
                'data-dispatch-action' => 'TYPO3.WindowManager.localOpen',
                'data-dispatch-args' => '["https:\/\/typo3.org\/about\/typo3-the-cms\/the-history-of-typo3\/#section",false,"newTYPO3frontendWindow"]',
            ],
            $attributes
        );
    }

    public static function isPreviewableWorksForPageRecordsDataProvider(): array
    {
        return [
            'standard page with valid doktype' => [['uid' => 1, 'doktype' => 1], true],
            'page with sysfolder doktype' => [['uid' => 1, 'doktype' => PageRepository::DOKTYPE_SYSFOLDER], false],
            'page with spacer doktype' => [['uid' => 1, 'doktype' => PageRepository::DOKTYPE_SPACER], false],
            'page with zero doktype' => [['uid' => 1, 'doktype' => 0], false],
            'page with negative doktype' => [['uid' => 1, 'doktype' => -1], false],
            'page with missing doktype' => [['uid' => 1], false],
            'page with delete placeholder' => [['uid' => 1, 'doktype' => 1, 't3ver_state' => VersionState::DELETE_PLACEHOLDER->value], false],
            'page with missing version state' => [['uid' => 1, 'doktype' => 1], true],
        ];
    }

    #[DataProvider('isPreviewableWorksForPageRecordsDataProvider')]
    #[Test]
    public function isPreviewableWorksForPageRecords(array $pageRecord, bool $expected): void
    {
        $subject = PreviewUriBuilder::create($pageRecord);
        self::assertSame($expected, $subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsFalseForZeroPageId(): void
    {
        $subject = PreviewUriBuilder::create(0);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsFalseForEmptyRecord(): void
    {
        $subject = PreviewUriBuilder::create([]);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsTrueForTtContentRecord(): void
    {
        $contentRecord = ['uid' => 1];
        $subject = PreviewUriBuilder::createForRecordPreview('tt_content', $contentRecord, 1);
        self::assertTrue($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsFalseForTtContentRecordOnSysfolderPage(): void
    {
        $contentRecord = ['uid' => 1];
        $subject = PreviewUriBuilder::createForRecordPreview('tt_content', $contentRecord, 2);
        self::assertFalse($subject->isPreviewable());
    }

    public static function translatedRecordUsesUidAccordingToUseDefaultLanguageRecordDataProvider(): array
    {
        return [
            'option not set uses default language record' => [9, 76],
            'option set to 1 uses default language record' => [10, 76],
            'option set to 0 uses translation' => [11, 879],
        ];
    }

    #[DataProvider('translatedRecordUsesUidAccordingToUseDefaultLanguageRecordDataProvider')]
    #[Test]
    public function translatedRecordUsesUidAccordingToUseDefaultLanguageRecord(int $pageId, int $expectedUid): void
    {
        $record = ['uid' => 879, 'pid' => $pageId, 'sys_language_uid' => 1, 'l10n_parent' => 76];
        $subject = PreviewUriBuilder::createForRecordPreview('tx_custom_table', $record, $pageId);
        $eventDispatcher = new class implements EventDispatcherInterface {
            public ?array $parameters = null;

            public function dispatch(object $event)
            {
                if ($event instanceof BeforePagePreviewUriGeneratedEvent) {
                    $this->parameters = $event->getAdditionalQueryParameters();
                    $event->setPreviewUri(new Uri('https://example.com/'));
                }
                return $event;
            }
        };
        GeneralUtility::addInstance(EventDispatcherInterface::class, $eventDispatcher);
        $subject->buildUri();

        self::assertSame($expectedUid, (int)($eventDispatcher->parameters['record_uid'] ?? 0));
    }

    #[Test]
    public function isPreviewableReturnsFalseForCustomTableWithoutTSconfig(): void
    {
        $customRecord = ['uid' => 1];
        $subject = PreviewUriBuilder::createForRecordPreview('tx_custom_table', $customRecord, 1);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsTrueForCustomTableWithTSconfig(): void
    {
        $customRecord = ['uid' => 1];
        $subject = PreviewUriBuilder::createForRecordPreview('tx_custom_table', $customRecord, 4);
        self::assertTrue($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableReturnsFalseForCustomTableRecordWithSysfolderPage(): void
    {
        $customRecord = ['uid' => 1];
        $subject = PreviewUriBuilder::createForRecordPreview('tx_custom_table', $customRecord, 5);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableRespectsCustomTSconfigDisableButtonForDokType(): void
    {
        $pageRecord = ['uid' => 6, 'doktype' => 1];
        $subject = PreviewUriBuilder::create($pageRecord);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableAllowsSysfolderWhenTSconfigOverridesDefaults(): void
    {
        $pageRecord = ['uid' => 7, 'doktype' => PageRepository::DOKTYPE_SYSFOLDER];
        $subject = PreviewUriBuilder::create($pageRecord);
        self::assertTrue($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableAllowsMultipleDokTypesInTSconfigDisable(): void
    {
        $pageRecord = ['uid' => 8, 'doktype' => 2];
        $subject = PreviewUriBuilder::create($pageRecord);
        self::assertFalse($subject->isPreviewable());
    }

    #[Test]
    public function isPreviewableAllowsDokTypeNotInTSconfigDisableList(): void
    {
        $pageRecord = ['uid' => 8, 'doktype' => 4];
        $subject = PreviewUriBuilder::create($pageRecord);
        self::assertTrue($subject->isPreviewable());
    }

    public static function simulatedTimeIsRoundedUpToFullMinutesDataProvider(): array
    {
        return [
            'starttime with seconds within the current minute simulates the next full minute' => [
                mktime(9, 13, 45, 8, 4, 2026),
                mktime(9, 13, 21, 8, 4, 2026),
                mktime(9, 14, 0, 8, 4, 2026),
            ],
            'starttime with seconds in the future simulates the next full minute' => [
                mktime(9, 12, 0, 8, 4, 2026),
                mktime(9, 13, 21, 8, 4, 2026),
                mktime(9, 14, 0, 8, 4, 2026),
            ],
            'starttime on a full minute in the future is simulated unchanged' => [
                mktime(9, 13, 45, 8, 4, 2026),
                mktime(9, 14, 0, 8, 4, 2026),
                mktime(9, 14, 0, 8, 4, 2026),
            ],
            'starttime on a full minute in the past is not simulated' => [
                mktime(9, 13, 45, 8, 4, 2026),
                mktime(9, 13, 0, 8, 4, 2026),
                null,
            ],
            'starttime with seconds covered by the current access time is not simulated' => [
                mktime(9, 14, 10, 8, 4, 2026),
                mktime(9, 13, 21, 8, 4, 2026),
                null,
            ],
            'unset starttime is not simulated' => [
                mktime(9, 13, 45, 8, 4, 2026),
                0,
                null,
            ],
        ];
    }

    #[DataProvider('simulatedTimeIsRoundedUpToFullMinutesDataProvider')]
    #[Test]
    public function simulatedTimeIsRoundedUpToFullMinutes(int $currentTime, int $startTime, ?int $expectedSimulatedTime): void
    {
        $pageInfo = ['uid' => 1, 'starttime' => $startTime, 'endtime' => 0];

        $parameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $this->createContextWithTime($currentTime), [$pageInfo]);

        self::assertSame($expectedSimulatedTime, $parameters['ADMCMD_simTime'] ?? null);
    }

    #[Test]
    public function simulatedTimeIsAppliedToDateAspectWithinPageRepositoryPrecision(): void
    {
        $startTime = mktime(9, 13, 21, 8, 4, 2026);
        $context = $this->createContextWithTime(mktime(9, 13, 45, 8, 4, 2026));
        $pageInfo = ['uid' => 1, 'starttime' => $startTime, 'endtime' => 0];

        PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $context, [$pageInfo]);

        // PageRepository builds its 'starttime' constraint from this very property, which is floored to 60 seconds
        self::assertGreaterThanOrEqual($startTime, $context->getPropertyFromAspect('date', 'accessTime'));
    }

    #[Test]
    public function simulatedTimeForEndTimeStaysOneSecondBeforeExpiration(): void
    {
        $endTime = mktime(9, 12, 30, 8, 4, 2026);
        $context = $this->createContextWithTime(mktime(9, 13, 45, 8, 4, 2026));
        $pageInfo = ['uid' => 1, 'starttime' => 0, 'endtime' => $endTime];

        $parameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $context, [$pageInfo]);

        self::assertSame($endTime - 1, $parameters['ADMCMD_simTime']);
        self::assertLessThan($endTime, $context->getPropertyFromAspect('date', 'accessTime'));
    }

    public static function previewLinkContainsRestrictionsOfPageAndParentPagesDataProvider(): array
    {
        return [
            'page needs a group' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '1',
                ],
                'parentPages' => [],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'page allows two groups' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '1,2',
                ],
                'parentPages' => [],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1,2',
                ],
            ],
            'parent page needs a group' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '2',
                ],
            ],
            'parent page needs a group, but does not extend it to subpages' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 0,
                        'fe_group' => '2',
                    ],
                ],
                'expectedParameters' => [],
            ],
            'parent and grandparent page need different groups' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '2,1',
                ],
            ],
            'page extends its group to subpages, parent page needs another group' => [
                'pageInfo' => [
                    'uid' => 3,
                    'extendToSubpages' => 1,
                    'fe_group' => '1',
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1,2',
                ],
            ],
            'page and parent page need different groups' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '1',
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1,2',
                ],
            ],
            'parent page extends no restriction, grandparent page needs a group' => [
                'pageInfo' => [
                    'uid' => 4,
                ],
                'parentPages' => [
                    [
                        'uid' => 3,
                        'extendToSubpages' => 1,
                        'fe_group' => '',
                    ],
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'parent page needs a group, but does not extend it to subpages, grandparent page needs another group' => [
                'pageInfo' => [
                    'uid' => 4,
                ],
                'parentPages' => [
                    [
                        'uid' => 3,
                        'extendToSubpages' => 0,
                        'fe_group' => '2',
                    ],
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'parent, grandparent and great-grandparent page restrict' => [
                'pageInfo' => [
                    'uid' => 4,
                ],
                'parentPages' => [
                    [
                        'uid' => 3,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'starttime' => 1800003600,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '2,1',
                    'ADMCMD_simTime' => '1800003600',
                ],
            ],
            'parent and grandparent page need the same group' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'page needs a group, parent page extends no restriction' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '1',
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'restriction of the page tree root is ignored' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 0,
                        'extendToSubpages' => 1,
                        'fe_group' => '2',
                    ],
                ],
                'expectedParameters' => [],
            ],
            'page is shown at any login' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '-2',
                ],
                'parentPages' => [],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '3',
                ],
            ],
            'parent page is shown at any login' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '-2',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '3',
                ],
            ],
            'parent page is shown at any login, grandparent page needs a group' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '-2',
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                ],
            ],
            'page is hidden at login' => [
                'pageInfo' => [
                    'uid' => 3,
                    'fe_group' => '-1',
                ],
                'parentPages' => [],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '-1',
                ],
            ],
            'parent page is hidden at login' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '-1',
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '-1',
                ],
            ],
            'parent page is disabled, which needs no parameter' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'hidden' => 1,
                    ],
                ],
                'expectedParameters' => [],
            ],
            'parent page needs a group, grandparent page starts in the future' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'fe_group' => '1',
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'starttime' => 1800003600,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simUser' => '1',
                    'ADMCMD_simTime' => '1800003600',
                ],
            ],
            'parent page starts later than grandparent page' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'starttime' => 1800007200,
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'starttime' => 1800003600,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1800007200',
                ],
            ],
            'grandparent page starts later than parent page' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'starttime' => 1800003600,
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'starttime' => 1800007200,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1800007200',
                ],
            ],
            'grandparent page expired earlier than parent page' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'endtime' => 1799996400,
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'endtime' => 1799992800,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1799992799',
                ],
            ],
            'parent page expired earlier than grandparent page' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'endtime' => 1799992800,
                    ],
                    [
                        'uid' => 1,
                        'extendToSubpages' => 1,
                        'endtime' => 1799996400,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1799992799',
                ],
            ],
            'parent page starts in the future' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'starttime' => 1800003600,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1800003600',
                ],
            ],
            'parent page starts in the future, but does not extend it to subpages' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 0,
                        'starttime' => 1800003600,
                    ],
                ],
                'expectedParameters' => [],
            ],
            'parent page has expired' => [
                'pageInfo' => [
                    'uid' => 3,
                ],
                'parentPages' => [
                    [
                        'uid' => 2,
                        'extendToSubpages' => 1,
                        'endtime' => 1799996400,
                    ],
                ],
                'expectedParameters' => [
                    'ADMCMD_simTime' => '1799996399',
                ],
            ],
        ];
    }

    #[DataProvider('previewLinkContainsRestrictionsOfPageAndParentPagesDataProvider')]
    #[Test]
    public function previewLinkContainsRestrictionsOfPageAndParentPages(array $pageInfo, array $parentPages, array $expectedParameters): void
    {
        $parameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $this->createContextWithTime(1800000000), [$pageInfo, ...$parentPages]);

        self::assertSame($expectedParameters, array_map(static fn(mixed $value): string => (string)$value, $parameters));
    }

    #[Test]
    public function previewLinkContainsNoGroupIfNoActiveFrontendGroupExists(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_groups')->update('fe_groups', ['hidden' => 1], ['uid' => 3]);
        $pageInfo = [
            'uid' => 3,
            'fe_group' => '-2',
        ];

        $parameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $this->createContextWithTime(1800000000), [$pageInfo]);

        self::assertSame([], $parameters);
    }

    #[Test]
    public function previewLinkUsesCurrentTimeOfContext(): void
    {
        $GLOBALS['EXEC_TIME'] = 1800000000;
        $context = $this->createContextWithTime(1800007200);
        $pageInfo = [
            'uid' => 3,
            'starttime' => 1800003600,
            'endtime' => 1800005400,
        ];

        $parameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages($pageInfo, $context, [$pageInfo]);

        self::assertSame(['ADMCMD_simTime' => 1800005399], $parameters);
    }

    #[Test]
    public function buildUriReturnsSameLinkWhenCalledTwice(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users_admin.csv');
        $this->setUpBackendUser(1);
        $this->writeSiteConfiguration('preview', $this->buildSiteConfiguration(1, 'https://example.com/'), [$this->buildDefaultLanguageConfiguration('EN', '/')]);
        $startTime = intdiv($this->get(Context::class)->getPropertyFromAspect('date', 'timestamp'), 60) * 60 + 3600;
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['starttime' => $startTime], ['uid' => 4]);
        $subject = PreviewUriBuilder::create(4);

        $firstUri = (string)$subject->buildUri();

        self::assertStringContainsString('ADMCMD_simTime=' . $startTime, $firstUri);
        self::assertSame($firstUri, (string)$subject->buildUri());
    }

    #[Test]
    public function buildUriDoesNotChangeTimeOfGivenContext(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users_admin.csv');
        $this->setUpBackendUser(1);
        $this->writeSiteConfiguration('preview', $this->buildSiteConfiguration(1, 'https://example.com/'), [$this->buildDefaultLanguageConfiguration('EN', '/')]);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['starttime' => 1800003600], ['uid' => 4]);
        $context = $this->createContextWithTime(1800000000);

        $uri = (string)PreviewUriBuilder::create(4)->buildUri(null, $context);

        self::assertStringContainsString('ADMCMD_simTime=1800003600', $uri);
        self::assertSame(1800000000, $context->getPropertyFromAspect('date', 'timestamp'));
    }

    private function createContextWithTime(int $timestamp): Context
    {
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(DateTimeFactory::createFromTimestamp($timestamp)));
        return $context;
    }
}
