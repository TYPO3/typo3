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

namespace TYPO3\CMS\Linkvalidator\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Html\Event\BrokenLinkAnalysisEvent;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Linkvalidator\EventListener\CheckBrokenRteLinkEventListener;
use TYPO3\CMS\Linkvalidator\Repository\BrokenLinkRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CheckBrokenRteLinkEventListenerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['linkvalidator'];

    private CheckBrokenRteLinkEventListener $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new CheckBrokenRteLinkEventListener(
            new BrokenLinkRepository()
        );
    }

    #[DataProvider('checkPageLinkTestDataProvider')]
    #[Test]
    public function checkPageLinkTest(string $linkType, array $linkData, bool $isMarkedAsBroken): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');

        $event = new BrokenLinkAnalysisEvent(
            $linkType,
            $linkData
        );

        $this->subject->checkPageLink($event);
        self::assertEquals($isMarkedAsBroken, $event->isBrokenLink());
    }

    public static function checkPageLinkTestDataProvider(): \Generator
    {
        yield 'No uid parameter given' => [
            'page',
            [
                'parameters' => 'alias=-',
                'type' => 'page',
            ],
            false,
        ];
        yield 'Page exist' => [
            'page',
            [
                'parameters' => 'alias=foo',
                'pageuid' => '2',
                'type' => 'page',
            ],
            false,
        ];
        yield 'Page not found' => [
            'page',
            [
                'parameters' => 'alias=foo',
                'pageuid' => '12345',
                'type' => 'page',
            ],
            true,
        ];
    }

    public static function checkRecordLinkTestDataProvider(): \Generator
    {
        yield 'broken link found in rich text field' => [['type' => 'record', 'identifier' => 'content', 'uid' => '99'], true];
        yield 'broken link with fragment found in link field' => [['type' => 'record', 'identifier' => 'news', 'uid' => '98', 'fragment' => 'top'], true];
        yield 'broken link with target page' => [['type' => 'record', 'identifier' => 'content', 'uid' => '97', 'pageUid' => 20], true];
        yield 'link with another target page not reported as broken' => [['type' => 'record', 'identifier' => 'content', 'uid' => '97'], false];
        yield 'link not reported as broken' => [['type' => 'record', 'identifier' => 'content', 'uid' => '1'], false];
        yield 'link of another identifier not reported as broken' => [['type' => 'record', 'identifier' => 'news', 'uid' => '99'], false];
    }

    #[DataProvider('checkRecordLinkTestDataProvider')]
    #[Test]
    public function checkRecordLinkTest(array $linkData, bool $isMarkedAsBroken): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/broken_record_links.csv');

        $event = new BrokenLinkAnalysisEvent('record', $linkData);

        $this->subject->checkRecordLink($event);
        self::assertTrue($event->isPropagationStopped());
        self::assertSame($isMarkedAsBroken, $event->isBrokenLink());
    }

    public static function checkFileLinkTestDataProvider(): \Generator
    {
        yield 'File link of a rich text field is broken' => [88, true];
        yield 'File link of a link field is broken' => [89, true];
        yield 'File link is not broken' => [90, false];
    }

    #[DataProvider('checkFileLinkTestDataProvider')]
    #[Test]
    public function checkFileLinkTest(int $fileUid, bool $isMarkedAsBroken): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/broken_file_links.csv');
        $file = self::createStub(FileInterface::class);
        $file->method('hasProperty')->willReturn(true);
        $file->method('getProperty')->willReturn($fileUid);
        $event = new BrokenLinkAnalysisEvent('file', ['type' => 'file', 'file' => $file]);

        $this->subject->checkFileLink($event);

        self::assertSame($isMarkedAsBroken, $event->isBrokenLink());
    }
}
