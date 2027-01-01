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

namespace TYPO3\CMS\Core\Tests\Unit\Html;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Html\RteHtmlParser;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class RteHtmlParserTest extends UnitTestCase
{
    private array $procOptions = ['overruleMode' => 'default', 'allowTagsOutside' => 'hr,abbr,figure'];

    /**
     * Data provider for hrTagCorrectlyTransformedOnWayToDataBase
     */
    public static function hrTagCorrectlyTransformedOnWayToDataBaseDataProvider(): array
    {
        return [
            'Single hr' => [
                '<hr />',
                '<hr />',
            ],
            'Non-xhtml single hr' => [
                '<hr/>',
                '<hr />',
            ],
            'Double hr' => [
                '<hr /><hr />',
                '<hr />' . CRLF . '<hr />',
            ],
            'Linebreak followed by hr' => [
                CRLF . '<hr />',
                '<hr />',
            ],
            'White space followed by hr' => [
                ' <hr />',
                ' ' . CRLF . '<hr />',
            ],
            'White space followed linebreak and hr' => [
                ' ' . CRLF . '<hr />',
                ' ' . CRLF . '<hr />',
            ],
            'br followed by hr' => [
                '<br /><hr />',
                '<br />' . CRLF . '<hr />',
            ],
            'br followed by linebreak and hr' => [
                '<br />' . CRLF . '<hr />',
                '<br />' . CRLF . '<hr />',
            ],
            'Preserved div followed by hr' => [
                '<div>Some text</div><hr />',
                '<div>Some text</div>' . CRLF . '<hr />',
            ],
            'Preserved div followed by linebreak and hr' => [
                '<div>Some text</div>' . CRLF . '<hr />',
                '<div>Some text</div>' . CRLF . '<hr />',
            ],
            'h1 followed by linebreak and hr' => [
                '<h1>Some text</h1>' . CRLF . '<hr />',
                '<h1>Some text</h1>' . CRLF . '<hr />',
            ],
            'Paragraph followed by linebreak and hr' => [
                '<p>Some text</p>' . CRLF . '<hr />',
                '<p>Some text</p>' . CRLF . '<hr />',
            ],
            'Some text without HTML tags' => [
                'Some text',
                'Some text',
            ],
            'Some text followed by hr' => [
                'Some text<hr />',
                'Some text' . CRLF . '<hr />',
            ],
            'Some text followed by linebreak and hr' => [
                'Some text' . CRLF . '<hr />',
                'Some text' . CRLF . '<hr />',
            ],
        ];
    }

    #[DataProvider('hrTagCorrectlyTransformedOnWayToDataBaseDataProvider')]
    #[Test]
    public function hrTagCorrectlyTransformedOnWayToDataBase($content, $expectedResult): void
    {
        // @todo Explicitly disabled HTML Sanitizer (since it is based on HTML5)
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.backend.htmlSanitizeRte'] = false;
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForPersistence($content, $this->procOptions));
    }

    /**
     * Data provider for hrTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider
     */
    public static function hrTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider(): array
    {
        return [
            'Single hr' => [
                '<hr />',
                '<hr />',
            ],
            'Non-xhtml single hr' => [
                '<hr/>',
                '<hr />',
            ],
            'Double hr' => [
                '<hr /><hr />',
                '<hr />' . CRLF . '<hr />',
            ],
            'Linebreak followed by hr' => [
                CRLF . '<hr />',
                '<hr />',
            ],
            'White space followed by hr' => [
                ' <hr />',
                '<p>&nbsp;</p>' . CRLF . '<hr />',
            ],
            'White space followed by linebreak and hr' => [
                ' ' . CRLF . '<hr />',
                '<p>&nbsp;</p>' . CRLF . '<hr />',
            ],
            'br followed by hr' => [
                '<br /><hr />',
                '<p><br /></p>' . CRLF . '<hr />',
            ],
            'br followed by linebreak and hr' => [
                '<br />' . CRLF . '<hr />',
                '<p><br /></p>' . CRLF . '<hr />',
            ],
            'Preserved div followed by hr' => [
                '<div>Some text</div><hr />',
                '<div><p>Some text</p></div>' . CRLF . '<hr />',
            ],
            'Preserved div followed by linebreak and hr' => [
                '<div>Some text</div>' . CRLF . '<hr />',
                '<div><p>Some text</p></div>' . CRLF . '<hr />',
            ],
            'h1 followed by linebreak and hr' => [
                '<h1>Some text</h1>' . CRLF . '<hr />',
                '<h1>Some text</h1>' . CRLF . '<hr />',
            ],
            'Paragraph followed by linebreak and hr' => [
                '<p>Some text</p>' . CRLF . '<hr />',
                '<p>Some text</p>' . CRLF . '<hr />',
            ],
            'Some text followed by hr' => [
                'Some text<hr />',
                '<p>Some text</p>' . CRLF . '<hr />',
            ],
            'Some text followed by linebreak and hr' => [
                'Some text' . CRLF . '<hr />',
                '<p>Some text</p>' . CRLF . '<hr />',
            ],
        ];
    }

    #[DataProvider('hrTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider')]
    #[Test]
    public function hrTagCorrectlyTransformedOnWayToDatabaseAndBackToRte($content, $expectedResult): void
    {
        // @todo Explicitly disabled HTML Sanitizer (since it is based on HTML5)
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.backend.htmlSanitizeRte'] = false;
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForRichTextEditor($subject->transformTextForPersistence($content, $this->procOptions), $this->procOptions));
    }

    /**
     * Data provider for brTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider
     */
    public static function brTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider(): array
    {
        return [
            '<br>' => [
                '<p>foo<br>bar</p>',
                '<p>foo<br />bar</p>',
            ],
            '<br/> without white space' => [
                '<p>foo<br/>bar</p>',
                '<p>foo<br />bar</p>',
            ],
            '<br /> with whitespace' => [
                '<p>foo<br />bar</p>',
                '<p>foo<br />bar</p>',
            ],
        ];
    }

    #[DataProvider('brTagCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider')]
    #[Test]
    public function brTagCorrectlyTransformedOnWayToDatabaseAndBackToRte($content, $expectedResult): void
    {
        // @todo Explicitly disabled HTML Sanitizer (since it is based on HTML5)
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.backend.htmlSanitizeRte'] = false;
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForRichTextEditor($subject->transformTextForPersistence($content, $this->procOptions), $this->procOptions));
    }

    /**
     * Data provider for paragraphCorrectlyTransformedOnWayToDatabase
     */
    public static function paragraphCorrectlyTransformedOnWayToDatabaseProvider(): array
    {
        return [
            'Empty string' => [
                '',
                '',
            ],
            'Linebreak' => [
                CRLF,
                '',
            ],
            'Double linebreak' => [
                CRLF . CRLF,
                '',
            ],
            'Empty paragraph' => [
                '<p></p>',
                CRLF,
            ],
            'Double empty paragraph' => [
                '<p></p><p></p>',
                CRLF . CRLF,
            ],
            'Spacing paragraph' => [
                '<p>&nbsp;</p>',
                CRLF,
            ],
            'Double spacing paragraph' => [
                '<p>&nbsp;</p><p>&nbsp;</p>',
                CRLF . CRLF,
            ],
            'Plain text' => [
                'plain text',
                'plain text',
            ],
            'Plain text followed by linebreak' => [
                'plain text' . CRLF,
                'plain text ',
            ],
            'Paragraph' => [
                '<p>paragraph</p>',
                '<p>paragraph</p>',
            ],
            'Paragraph followed by paragraph' => [
                '<p>paragraph1</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Double spacing paragraph with text' => [
                '<p>&nbsp;</p><p>&nbsp;</p><p>paragraph1</p>',
                CRLF . CRLF . '<p>paragraph1</p>',
            ],
            'Paragraph followed by linebreak' => [
                '<p>paragraph</p>' . CRLF,
                '<p>paragraph</p>',
            ],
            'Paragraph followed by spacing paragraph' => [
                '<p>paragraph</p><p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . CRLF,
            ],
            'Paragraph followed by spacing paragraph, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . CRLF,
            ],
            'Paragraph followed by double spacing paragraph' => [
                '<p>paragraph</p><p>&nbsp;</p><p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . CRLF . CRLF,
            ],
            'Paragraph followed by double spacing paragraph, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . CRLF . CRLF,
            ],
            'Paragraph followed by spacing paragraph and by paragraph' => [
                '<p>paragraph1</p><p>&nbsp;</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by spacing paragraph and by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by double spacing paragraph and by paragraph' => [
                '<p>paragraph1</p><p>&nbsp;</p><p>&nbsp;</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . CRLF . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by double spacing paragraph and by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . CRLF . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by block' => [
                '<p>paragraph</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by spacing paragraph and block' => [
                '<p>paragraph</p><p>&nbsp;</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by spacing paragraph and block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by double spacing paragraph and block' => [
                '<p>paragraph</p><p>&nbsp;</p><p>&nbsp;</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . CRLF . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by double spacing paragraph and block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . CRLF . CRLF . '<h1>block</h1>',
            ],
            'Block followed by block' => [
                '<h1>block1</h1><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by empty paragraph and block' => [
                '<h1>block1</h1><p></p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by empty paragraph and block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p></p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by spacing paragraph' => [
                '<h1>block1</h1><p>&nbsp;</p>',
                '<h1>block1</h1>' . CRLF . CRLF,
            ],
            'Block followed by spacing paragraph, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>',
                '<h1>block1</h1>' . CRLF . CRLF,
            ],
            'Block followed by spacing paragraph and block' => [
                '<h1>block1</h1><p>&nbsp;</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by spacing paragraph and block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by double spacing paragraph and by block' => [
                '<h1>block1</h1><p>&nbsp;</p><p>&nbsp;</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by double spacing paragraph and by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by paragraph and block' => [
                '<h1>block1</h1><p>paragraph</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by paragraph and block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by paragraph, spacing paragraph and block' => [
                '<h1>block1</h1><p>paragraph</p><p>&nbsp;</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by paragraph, spacing paragraph and block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . CRLF . '<h1>block2</h1>',
            ],
        ];
    }

    #[DataProvider('paragraphCorrectlyTransformedOnWayToDatabaseProvider')]
    #[Test]
    public function paragraphCorrectlyTransformedOnWayToDatabase($content, $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForPersistence($content, $this->procOptions));
    }

    /**
     * Data provider for lineBreakCorrectlyTransformedOnWayToRte
     */
    public static function lineBreakCorrectlyTransformedOnWayToRteProvider(): array
    {
        return [
            'Empty string' => [
                '',
                '',
            ],
            'Single linebreak' => [
                CRLF,
                '<p>&nbsp;</p>',
            ],
            'Double linebreak' => [
                CRLF . CRLF,
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Triple linebreak' => [
                CRLF . CRLF . CRLF,
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph' => [
                'paragraph',
                '<p>paragraph</p>',
            ],
            'Paragraph followed by single linebreak' => [
                'paragraph' . CRLF,
                '<p>paragraph</p>',
            ],
            'Paragraph followed by double linebreak' => [
                'paragraph' . CRLF . CRLF,
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph followed by triple linebreak' => [
                'paragraph' . CRLF . CRLF . CRLF,
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph followed by paragraph' => [
                'paragraph1' . CRLF . 'paragraph2',
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by double linebreak and paragraph' => [
                'paragraph1' . CRLF . CRLF . 'paragraph2',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by triple linebreak and paragraph' => [
                'paragraph1' . CRLF . CRLF . CRLF . 'paragraph2',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by block' => [
                'paragraph<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by linebreak and block' => [
                'paragraph' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by double linebreak and block' => [
                'paragraph' . CRLF . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by triple linebreak and block' => [
                'paragraph' . CRLF . CRLF . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Block followed by block' => [
                '<h1>block1</h1><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by single linebreak and block' => [
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by double linebreak and block' => [
                '<h1>block1</h1>' . CRLF . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by triple linebreak and block' => [
                '<h1>block1</h1>' . CRLF . CRLF . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by paragraph and block' => [
                '<h1>block1</h1>' . CRLF . 'paragraph' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>paragraph</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Linebreak before the closing tag of a paragraph' => [
                '<p>paragraph' . CRLF . '</p>',
                '<p>paragraph' . CRLF . '</p>',
            ],
            'Linebreak before the closing tag of a paragraph followed by block' => [
                '<p>paragraph' . CRLF . '</p><ul><li>list item</li></ul>',
                '<p>paragraph' . CRLF . '</p>' . CRLF . '<ul><li>list item</li></ul>',
            ],
            'Linebreak after the opening tag of a paragraph' => [
                '<p>' . CRLF . 'paragraph</p>',
                '<p>' . CRLF . 'paragraph</p>',
            ],
            'Linebreak within the text of a paragraph' => [
                '<p>first' . CRLF . 'second</p>',
                '<p>first' . CRLF . 'second</p>',
            ],
        ];
    }

    #[DataProvider('lineBreakCorrectlyTransformedOnWayToRTEProvider')]
    #[Test]
    public function lineBreakCorrectlyTransformedOnWayToRTE($content, $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForRichTextEditor($content, $this->procOptions));
    }

    /**
     * Data provider for paragraphCorrectlyTransformedOnWayToDatabaseAndBackToRte
     */
    public static function paragraphCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider(): array
    {
        return [
            'Empty string' => [
                '',
                '',
            ],
            'Empty paragraph' => [
                '<p></p>',
                '<p>&nbsp;</p>',
            ],
            'Double empty paragraph' => [
                '<p></p><p></p>',
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Triple empty paragraph' => [
                '<p></p><p></p><p></p>',
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Plain text' => [
                'plain text',
                '<p>plain text</p>',
            ],
            'Plain text followed by linebreak' => [
                'plain text' . CRLF,
                '<p>plain text </p>',
            ],
            'Plain text followed by paragraph' => [
                'plain text<p>paragraph</p>',
                '<p>plain text</p>' . CRLF . '<p>paragraph</p>',
            ],
            'Paragraph with a linebreak before its closing tag' => [
                '<p>paragraph' . CRLF . '</p>',
                '<p>paragraph </p>',
            ],
            'Paragraph with a linebreak before its closing tag followed by block' => [
                '<p>paragraph' . CRLF . '</p><ul><li>list item</li></ul>',
                '<p>paragraph </p>' . CRLF . '<ul><li>list item</li></ul>',
            ],
            'Spacing paragraph' => [
                '<p>&nbsp;</p>',
                '<p>&nbsp;</p>',
            ],
            'Double spacing paragraph' => [
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
                '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph' => [
                '<p>paragraph</p>',
                '<p>paragraph</p>',
            ],
            'Paragraph followed by linebreak' => [
                '<p>paragraph</p>' . CRLF,
                '<p>paragraph</p>',
            ],
            'Paragraph followed by spacing paragraph' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph followed by double spacing paragraph' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>',
            ],
            'Paragraph followed by paragraph' => [
                '<p>paragraph1</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by spacing paragraph and by paragraph' => [
                '<p>paragraph1</p><p>&nbsp;</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by spacing paragraph and by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by double spacing paragraph and by paragraph' => [
                '<p>paragraph1</p><p>&nbsp;</p><p>&nbsp;</p><p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by double spacing paragraph and by paragraph, linebreak-separated' => [
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
                '<p>paragraph1</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>paragraph2</p>',
            ],
            'Paragraph followed by block' => [
                '<p>paragraph</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by spacing paragraph and by block' => [
                '<p>paragraph</p><p>&nbsp;</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by spacing paragraph and by block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by double spacing paragraph and by block' => [
                '<p>paragraph</p><p>&nbsp;</p><p>&nbsp;</p><h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Paragraph followed by double spacing paragraph and by block, linebreak-separated' => [
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
                '<p>paragraph</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block</h1>',
            ],
            'Block followed by block' => [
                '<h1>block1</h1><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by empty paragraph and by block' => [
                '<h1>block1</h1><p></p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by empty paragraph and by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p></p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by spacing paragraph and by block' => [
                '<h1>block1</h1><p>&nbsp;</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by spacing paragraph and by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by double spacing paragraph and by block' => [
                '<h1>block1</h1><p>&nbsp;</p><p>&nbsp;</p><h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
            'Block followed by double spacing paragraph and by block, linebreak-separated' => [
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
                '<h1>block1</h1>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<p>&nbsp;</p>' . CRLF . '<h1>block2</h1>',
            ],
        ];
    }

    #[DataProvider('paragraphCorrectlyTransformedOnWayToDatabaseAndBackToRteProvider')]
    #[Test]
    public function paragraphCorrectlyTransformedOnWayToDatabaseAndBackToRte($content, $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForRichTextEditor($subject->transformTextForPersistence($content, $this->procOptions), $this->procOptions));
    }

    /**
     * Data provider for anchorCorrectlyTransformedOnWayToDatabase
     */
    public static function anchorCorrectlyTransformedOnWayToDatabaseProvider(): array
    {
        return [
            [
                '<p><a name="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a name="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a name="some_anchor" id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a name="some_anchor" id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a id="some_anchor">Some text inside the anchor</a></p>',
                '<p><a id="some_anchor">Some text inside the anchor</a></p>',
            ],
        ];
    }

    #[DataProvider('anchorCorrectlyTransformedOnWayToDatabaseProvider')]
    #[Test]
    public function anchorCorrectlyTransformedOnWayToDatabase(string $content, string $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForPersistence($content, $this->procOptions));
    }

    /**
     * Data provider for anchorCorrectlyTransformedOnWayToDatabaseAndBackToRTE
     */
    public static function anchorCorrectlyTransformedOnWayToDatabaseAndBackToRTEProvider(): array
    {
        return [
            [
                '<p><a name="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a name="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a name="some_anchor" id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
                '<p><a name="some_anchor" id="some_anchor"></a></p>' . CRLF . '<h3>Some headline here</h3>',
            ],
            [
                '<p><a id="some_anchor">Some text inside the anchor</a></p>',
                '<p><a id="some_anchor">Some text inside the anchor</a></p>',
            ],
        ];
    }

    #[DataProvider('anchorCorrectlyTransformedOnWayToDatabaseAndBackToRTEProvider')]
    #[Test]
    public function anchorCorrectlyTransformedOnWayToDatabaseAndBackToRTE(string $content, string $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals($expectedResult, $subject->transformTextForRichTextEditor($subject->transformTextForPersistence($content, $this->procOptions), $this->procOptions));
    }

    public static function singleQuoteEntityInAttributeIsNotDoubleEncodedOnWayToRteDataProvider(): array
    {
        return [
            'named entity' => ['<p><a href="https://example.com" title="I&apos;m the link">link</a></p>'],
            'numeric entity' => ['<p><a href="https://example.com" title="I&#039;m the link">link</a></p>'],
        ];
    }

    #[DataProvider('singleQuoteEntityInAttributeIsNotDoubleEncodedOnWayToRteDataProvider')]
    #[Test]
    public function singleQuoteEntityInAttributeIsStableOnRepeatedSaving(string $content): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $persisted = $subject->transformTextForPersistence($content, $this->procOptions);
        $persistedAgain = $subject->transformTextForPersistence(
            $subject->transformTextForRichTextEditor($persisted, $this->procOptions),
            $this->procOptions
        );
        self::assertSame($persisted, $persistedAgain);
        self::assertStringNotContainsString('&amp;', $persistedAgain);
    }

    #[DataProvider('singleQuoteEntityInAttributeIsNotDoubleEncodedOnWayToRteDataProvider')]
    #[Test]
    public function singleQuoteEntityInAttributeIsNotDoubleEncodedOnWayToRte(string $content): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertSame(
            '<p><a href="https://example.com" title="I&#039;m the link">link</a></p>',
            $subject->transformTextForRichTextEditor($content, $this->procOptions)
        );
    }

    #[Test]
    public function allowTagsOutsidePreventsWrappingTaginPTag(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals('<abbr>Allowed outside of p-tag</abbr>', $subject->transformTextForRichTextEditor('<abbr>Allowed outside of p-tag</abbr>', $this->procOptions));
        self::assertEquals('<p><span>Not allowed outside of p-tag</span></p>', $subject->transformTextForRichTextEditor('<span>Not allowed outside of p-tag</span>', $this->procOptions));
    }

    public static function allowAttributesRestrictsAttributesOfParagraphTagsDataProvider(): array
    {
        return [
            'comma separated list' => [['allowAttributes' => 'class,id']],
            'array' => [['allowAttributes.' => ['class', 'id']]],
        ];
    }

    #[DataProvider('allowAttributesRestrictsAttributesOfParagraphTagsDataProvider')]
    #[Test]
    public function allowAttributesRestrictsAttributesOfParagraphTags(array $options): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $result = $subject->transformTextForPersistence(
            '<p class="a" id="b" title="c" dir="ltr">Text</p>',
            ['mode' => 'default'] + $options
        );
        self::assertSame('<p class="a" id="b">Text</p>', $result);
    }

    #[Test]
    public function processingOptionsAreNotAppliedToFollowingTransformationForRichTextEditor(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $content = '<abbr>Text</abbr>';
        self::assertSame(
            '<abbr>Text</abbr>',
            $subject->transformTextForRichTextEditor($content, ['mode' => 'default', 'allowTagsOutside' => 'abbr'])
        );
        self::assertSame(
            '<p><abbr>Text</abbr></p>',
            $subject->transformTextForRichTextEditor($content, ['mode' => 'default'])
        );
    }

    #[Test]
    public function defaultsOfExtendingClassAreKeptAfterTransformationWithProcessingOptions(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new class ($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher)) extends RteHtmlParser {
            protected array $allowedAttributesForParagraphTags = ['title'];

            public function __construct(NoopEventDispatcher $eventDispatcher, NullLogger $logger, LinkService $linkService)
            {
                parent::__construct($eventDispatcher, $logger, $linkService);
                $this->allowedAttributesForParagraphTags[] = 'dir';
            }
        };
        $content = '<p class="a" title="c" dir="ltr">Text</p>';
        self::assertSame(
            '<p class="a">Text</p>',
            $subject->transformTextForPersistence($content, ['mode' => 'default', 'allowAttributes.' => ['class']])
        );
        self::assertSame(
            '<p title="c" dir="ltr">Text</p>',
            $subject->transformTextForPersistence($content, ['mode' => 'default'])
        );
    }

    #[Test]
    public function propertyChangedOnceByExtendingClassIsKeptForFollowingTransformations(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new class ($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher)) extends RteHtmlParser {
            private bool $initialized = false;

            protected function setProcessingConfiguration(array $processingConfiguration): void
            {
                parent::setProcessingConfiguration($processingConfiguration);
                if (!$this->initialized) {
                    $this->initialized = true;
                    $this->blockElementList .= ',CUSTOM-BLOCK';
                    $this->allowedAttributesForParagraphTags[] = 'data-foo';
                    $this->allowedTagsOutsideOfParagraphs[] = 'abbr';
                    $this->TS_transform_db_safecounter = 200;
                }
            }
        };
        $content = '<p data-foo="bar">Text</p><custom-block>Block</custom-block>';
        $expected = '<p data-foo="bar">Text</p>' . CRLF . '<custom-block>Block</custom-block>';
        self::assertSame($expected, $subject->transformTextForPersistence($content, ['mode' => 'default']));
        self::assertSame($expected, $subject->transformTextForPersistence($content, ['mode' => 'default']));
        self::assertSame('<abbr>Text</abbr>', $subject->transformTextForRichTextEditor('<abbr>Text</abbr>', ['mode' => 'default']));
        self::assertSame('<abbr>Text</abbr>', $subject->transformTextForRichTextEditor('<abbr>Text</abbr>', ['mode' => 'default']));
        $nestedContent = str_repeat('<div>', 150) . '<p data-bar="baz">Text</p>' . str_repeat('</div>', 150);
        $firstResult = $subject->transformTextForPersistence($nestedContent, ['mode' => 'default']);
        $secondResult = $subject->transformTextForPersistence($nestedContent, ['mode' => 'default']);
        self::assertStringContainsString('<p>Text</p>', $firstResult);
        self::assertStringContainsString('<p>Text</p>', $secondResult);
    }

    #[Test]
    public function processingOptionsAreNotKeptIfEventListenerUsesSameObject(): void
    {
        $eventDispatcher = new class implements EventDispatcherInterface {
            public ?\Closure $listener = null;

            public function dispatch(object $event): object
            {
                $listener = $this->listener;
                $this->listener = null;
                $listener?->__invoke();
                return $event;
            }
        };
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $content = '<p class="a" id="b">Text</p>';
        $eventDispatcher->listener = static function () use ($subject, $content): void {
            $subject->transformTextForPersistence($content, ['mode' => 'default']);
        };
        self::assertSame(
            '<p class="a">Text</p>',
            $subject->transformTextForPersistence($content, ['mode' => 'default', 'allowAttributes.' => ['class']])
        );
        self::assertSame(
            '<p class="a" id="b">Text</p>',
            $subject->transformTextForPersistence($content, ['mode' => 'default'])
        );
    }

    #[Test]
    public function tooDeeplyNestedContentDoesNotAffectFollowingTransformation(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $subject->transformTextForPersistence(
            str_repeat('<div>', 99) . str_repeat('<div>Text</div>', 100) . str_repeat('</div>', 99),
            ['mode' => 'default']
        );
        self::assertSame(
            '<p class="a">Text</p>',
            $subject->transformTextForPersistence('<p class="a" data-foo="bar">Text</p>', ['mode' => 'default'])
        );
    }

    public static function paragraphWithSpaceAndEmbeddedContentIsKeptOnWayToDatabaseDataProvider(): array
    {
        return [
            'audio with source' => [
                '<p>&nbsp;' . LF . '<audio controls=""><source src="/fileadmin/audio.mp3" type="audio/mpeg" /></audio>' . LF . '</p>',
                '<audio',
            ],
            'video with source' => [
                '<p>&nbsp;<video controls=""><source src="/fileadmin/video.mp4" type="video/mp4" /></video></p>',
                '<video',
            ],
            'video with src' => [
                '<p>&nbsp;<video src="/fileadmin/video.mp4"></video></p>',
                '<video',
            ],
            'iframe' => [
                '<p>&nbsp;<iframe src="https://example.org/embed"></iframe></p>',
                '<iframe',
            ],
            'img' => [
                '<p>&nbsp;<img src="/fileadmin/image.jpg" alt="" /></p>',
                '<img',
            ],
        ];
    }

    #[DataProvider('paragraphWithSpaceAndEmbeddedContentIsKeptOnWayToDatabaseDataProvider')]
    #[Test]
    public function paragraphWithSpaceAndEmbeddedContentIsKeptOnWayToDatabase(string $content, string $expectedTag): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $result = $subject->transformTextForPersistence($content, [
            'mode' => 'default',
            'allowTags' => 'audio,video,source,iframe,img',
        ]);
        self::assertStringContainsString($expectedTag, $result);
    }

    #[Test]
    public function tableAndFigureApplyCorrectlyOutsideOfParagraphTags(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        self::assertEquals('<figure class="table">' . CRLF . '<table>Allowed outside of p-tag</table>' . CRLF . '</figure>', $subject->transformTextForRichTextEditor('<figure class="table">' . CRLF . '<table>Allowed outside of p-tag</table>' . CRLF . '</figure>', $this->procOptions));
        self::assertEquals('<figure class="table">' . CRLF . '<table>Allowed outside of p-tag</table>' . CRLF . '<figcaption>My Logo</figcaption></figure>', $subject->transformTextForRichTextEditor('<figure class="table">' . CRLF . '<table>Allowed outside of p-tag</table>' . CRLF . '<figcaption>My Logo</figcaption></figure>', $this->procOptions));
    }

    public static function detailsElementIsKeptOnWayToDatabaseAndBackToRteDataProvider(): array
    {
        return [
            'summary and paragraph' => [
                '<details><summary>Details</summary><p>Something small enough to escape casual notice.</p></details>',
                '<details><summary>Details</summary><p>Something small enough to escape casual notice.</p></details>',
            ],
            'summary and multiple paragraphs with attributes' => [
                '<details class="faq" open><summary class="faq-title">Details</summary><p>First</p><p>Second</p></details>',
                '<details class="faq" open><summary class="faq-title">Details</summary><p>First</p><p>Second</p></details>',
            ],
            'surrounded by paragraphs' => [
                '<p>Before</p><details><summary>Details</summary><p>Inside</p></details><p>After</p>',
                '<p>Before</p>' . CRLF . '<details><summary>Details</summary><p>Inside</p></details>' . CRLF . '<p>After</p>',
            ],
        ];
    }

    #[DataProvider('detailsElementIsKeptOnWayToDatabaseAndBackToRteDataProvider')]
    #[Test]
    public function detailsElementIsKeptOnWayToDatabaseAndBackToRte(string $content, string $expectedResult): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $processingConfiguration = ['mode' => 'default', 'allowTags' => 'details,summary'];
        $databaseContent = $subject->transformTextForPersistence($content, $processingConfiguration);
        self::assertSame($expectedResult, $databaseContent);
        self::assertSame($expectedResult, $subject->transformTextForRichTextEditor($databaseContent, $processingConfiguration));
    }

    #[Test]
    public function resetsAllowTagsWhenProcessingConfigurationChanges(): void
    {
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), new LinkService($eventDispatcher));
        $input = '<remove>Foo</remove><keep>Bar</keep>';
        $transformed = 'Foo<keep>Bar</keep>';
        $result = $subject->transformTextForPersistence($input, [
            'mode' => 'default',
            'allowTags' => 'keep',
        ]);
        self::assertEquals($transformed, $result);
        $result = $subject->transformTextForPersistence($input, [
            'mode' => 'default',
            'allowTags' => 'keep,remove',
        ]);
        self::assertEquals($input, $result);
    }

    #[Test]
    public function emptyAttributesAreKeptOnAnchorTags(): void
    {
        $linkServiceMock = $this->getMockBuilder(LinkService::class)->disableOriginalConstructor()->getMock();
        $linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with('t3://file?uid=123')->willReturn(
            [
                'type' => LinkService::TYPE_FILE,
                'file' => '123',
            ]
        );
        $eventDispatcher = new NoopEventDispatcher();
        $subject = new RteHtmlParser($eventDispatcher, new NullLogger(), $linkServiceMock);
        $input = '<a href="t3://file?uid=123" download>Download Image</a>';
        $result = $subject->transformTextForPersistence($input, [
            'mode' => 'ts_links',
        ]);
        self::assertStringContainsString('download', $result);
    }
}
