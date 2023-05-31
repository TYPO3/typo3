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

namespace TYPO3\CMS\Core\Tests\Functional\Database;

use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\SoftReference\AbstractSoftReferenceParser;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserFactory;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ReferenceIndexTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['seo'];
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield',
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_refindex_softref',
    ];

    #[Test]
    public function updateIndexRemovesRecordsOfNotExistingWorkspaces(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexRemoveNonExistingWorkspaceImport.csv');
        $result = $this->get(ReferenceIndex::class)->updateIndex(false);
        self::assertSame('Index table hosted 1 indexes for non-existing or deleted workspaces, now removed.', $result['errors'][0]);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexRemoveNonExistingWorkspaceResult.csv');
    }

    #[Test]
    public function updateIndexAddsReferenceToPageLinkCurrent(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexAddIndexPageLinkCurrent.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexAddIndexPageLinkCurrentResult.csv');
    }

    #[Test]
    public function updateIndexRemovesRecordsOfManyToManyForeignSideDeletedRows(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexRemovesRecordsOfManyToManyForeignSideDeletedRowsImport.csv');
        $result = $this->get(ReferenceIndex::class)->updateIndex(false);
        self::assertSame('Record sys_category:29 had 0 added indexes and 1 deleted indexes', $result['errors'][0]);
        self::assertSame('Record sys_category:30 had 0 added indexes and 1 deleted indexes', $result['errors'][1]);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexRemovesRecordsOfManyToManyForeignSideDeletedRowsResult.csv');
    }

    #[Test]
    public function updateIndexHandlesManyToManyForeignSideStartEndHiddenRows(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesManyToManyForeignSideStartEndHiddenRowsImport.csv');
        $result = $this->get(ReferenceIndex::class)->updateIndex(false);
        self::assertSame('Record sys_category:29 had 1 added indexes and 1 deleted indexes', $result['errors'][0]);
        self::assertSame('Record sys_category:30 had 4 added indexes and 4 deleted indexes', $result['errors'][1]);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesManyToManyForeignSideStartEndHiddenRowsResult.csv');
    }

    #[Test]
    public function updateIndexHandlesManyToManyForeignSideRowsOfMultipleTables(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesManyToManyForeignSideRowsOfMultipleTablesImport.csv');
        $result = $this->get(ReferenceIndex::class)->updateIndex(false);
        self::assertSame('Record sys_category:28 had 2 added indexes and 0 deleted indexes', $result['errors'][0]);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesManyToManyForeignSideRowsOfMultipleTablesResult.csv');
    }

    #[Test]
    public function updateIndexHandlesSoftrefForDbField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForDbFieldImport.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForDbFieldResult.csv');
    }

    #[Test]
    public function updateIndexAddsStringReferencesForTypolinksNotPointingToRecords(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForExternalLinkImport.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForExternalLinkResult.csv');
    }

    /**
     * A parser of an extension that still returns arrays: "external" was the type of URLs
     * before the typolink parsers created "string" substitutions, other types are not indexed.
     */
    #[IgnoreDeprecations]
    #[Test]
    public function updateIndexAddsStringReferencesForExternalSubstitutionsOfArrayRepresentation(): void
    {
        $this->get(SoftReferenceParserFactory::class)->addParser(
            new class extends AbstractSoftReferenceParser {
                public function parse(string $table, string $field, int $uid, string $content, string $structurePath = ''): SoftReferenceParserResult
                {
                    return SoftReferenceParserResult::create(
                        '{softref:abc} {softref:def}',
                        [
                            'abc:0' => ['matchString' => $content, 'subst' => ['type' => 'external', 'tokenID' => 'abc', 'tokenValue' => $content]],
                            'def:1' => ['matchString' => $content, 'subst' => ['type' => 'file', 'tokenID' => 'def', 'tokenValue' => $content]],
                        ]
                    );
                }
            },
            'test_array_representation'
        );
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForExternalSubstitutionImport.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForExternalSubstitutionResult.csv');
    }

    #[Test]
    public function updateIndexHandlesSoftrefForFlexFieldSheetField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForFlexFieldSheetFieldImport.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForFlexFieldSheetFieldResult.csv');
    }

    #[Test]
    public function updateIndexHandlesSoftrefForFlexFieldContainerElementFields(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForFlexFieldContainerElementFieldsImport.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ReferenceIndex/UpdateIndexHandlesSoftrefForFlexFieldContainerElementFieldsResult.csv');
    }
}
