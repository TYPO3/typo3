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

namespace TYPO3\CMS\Core\Tests\Unit\Domain\Persistence;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\AspectInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Domain\Persistence\RecordIdentityMap;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RecordIdentityMapTest extends UnitTestCase
{
    #[Test]
    public function findByIdentifierThrowsExceptionOnMissingRecord(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1720730774);

        (new RecordIdentityMap())->findByIdentifier('unknown', 123);
    }

    #[Test]
    public function addingAndFechtingOfRecordsWorks(): void
    {
        $recordId = 123;
        $mainType = 'tt_content';

        $subject = new RecordIdentityMap();
        $record = new RawRecord(
            $recordId,
            456,
            [],
            new ComputedProperties(null, null, null, null),
            $mainType
        );

        $context = new Context();
        $subject->add($record, $context);

        self::assertTrue($subject->has($record, $context));
        self::assertTrue($subject->hasIdentifier($mainType, $recordId));
        self::assertEquals($record, $subject->findByIdentifier($mainType, $recordId));
    }

    public static function variantsOfSameUidDataProvider(): \Generator
    {
        $record = static fn(?int $versionedUid = null, ?int $localizedUid = null): RawRecord => new RawRecord(
            123,
            456,
            [],
            new ComputedProperties($versionedUid, $localizedUid),
            'tt_content'
        );
        $context = static function (string $aspectName, AspectInterface $aspect): Context {
            $context = new Context();
            $context->setAspect($aspectName, $aspect);
            return $context;
        };
        yield 'language of the context' => [
            $record(),
            new Context(),
            $record(),
            $context('language', new LanguageAspect(1)),
        ];
        yield 'overlay type of the context' => [
            $record(),
            $context('language', new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_MIXED)),
            $record(),
            $context('language', new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_OFF)),
        ];
        yield 'workspace of the context' => [
            $record(),
            new Context(),
            $record(),
            $context('workspace', new WorkspaceAspect(1)),
        ];
        yield 'version of the record' => [$record(), new Context(), $record(versionedUid: 124), new Context()];
        yield 'translation of the record' => [$record(), new Context(), $record(localizedUid: 125), new Context()];
    }

    #[DataProvider('variantsOfSameUidDataProvider')]
    #[Test]
    public function variantsOfSameUidAreKeptApart(RawRecord $first, Context $firstContext, RawRecord $second, Context $secondContext): void
    {
        $subject = new RecordIdentityMap();
        $subject->add($first, $firstContext);

        self::assertFalse($subject->has($second, $secondContext));
        self::assertTrue($subject->hasIdentifier('tt_content', 123));

        $subject->add($second, $secondContext);

        self::assertSame($first, $subject->find($first, $firstContext));
        self::assertSame($second, $subject->find($second, $secondContext));
    }
}
