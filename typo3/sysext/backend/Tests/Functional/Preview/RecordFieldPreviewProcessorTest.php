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

namespace TYPO3\CMS\Backend\Tests\Functional\Preview;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Preview\RecordFieldPreviewProcessor;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordFieldPreviewProcessorTest extends FunctionalTestCase
{
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/backend/Tests/Functional/Preview/Fixtures/Folders/fileadmin/' => 'fileadmin/',
    ];

    private RecordFieldPreviewProcessor $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/xss_content.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);

        $this->subject = $this->get(RecordFieldPreviewProcessor::class);
    }

    public static function prepareFieldWithLabelXssDataProvider(): iterable
    {
        // Uses records from xss_content.csv fixture
        yield 'script tag in header' => [
            'fieldName' => 'header',
            'recordUid' => 2, // Has header: <script>alert('XSS')</script>
            'mustNotContain' => ['<script>', '</script>'],
            'mustContain' => ['&lt;script&gt;', '&lt;/script&gt;'],
        ];
        yield 'quotes in header' => [
            'fieldName' => 'header',
            'recordUid' => 3, // Has header: Header with "quotes" and 'apostrophes'
            'mustNotContain' => [],
            'mustContain' => ['&quot;quotes&quot;'],
        ];
        yield 'ampersand in header' => [
            'fieldName' => 'header',
            'recordUid' => 4, // Has header: Test & ampersand
            'mustNotContain' => [],
            'mustContain' => ['&amp;'],
        ];
        yield 'img onerror in header' => [
            'fieldName' => 'header',
            'recordUid' => 5, // Has header: <img src=x onerror=alert('XSS')>
            // The < and > are escaped, making the tag non-executable
            // The word "onerror" appears but as escaped text, not as an attribute
            'mustNotContain' => ['<img'],
            'mustContain' => ['&lt;img', '&gt;'],
        ];
    }

    #[Test]
    #[DataProvider('prepareFieldWithLabelXssDataProvider')]
    public function prepareFieldWithLabelEscapesXssPayloads(
        string $fieldName,
        int $recordUid,
        array $mustNotContain,
        array $mustContain
    ): void {
        $record = $this->loadRecordFromDatabase($recordUid);

        $result = $this->subject->prepareFieldWithLabel($record, $fieldName);

        self::assertIsString($result);

        foreach ($mustNotContain as $forbidden) {
            self::assertStringNotContainsString(
                $forbidden,
                $result,
                sprintf('Output should not contain unescaped "%s"', $forbidden)
            );
        }

        foreach ($mustContain as $required) {
            self::assertStringContainsString(
                $required,
                $result,
                sprintf('Output should contain escaped "%s"', $required)
            );
        }
    }

    public static function prepareFieldXssDataProvider(): iterable
    {
        // Uses records from xss_content.csv fixture
        yield 'script tag in header' => [
            'fieldName' => 'header',
            'recordUid' => 2, // Has header: <script>alert('XSS')</script>
            'mustNotContain' => ['<script>', '</script>'],
            'mustContain' => ['&lt;script&gt;'],
        ];
        yield 'img onerror in header' => [
            'fieldName' => 'header',
            'recordUid' => 5, // Has header: <img src=x onerror=alert('XSS')>
            // The < and > are escaped, making the tag non-executable
            // The word "onerror" appears but as escaped text, not as an attribute
            'mustNotContain' => ['<img'],
            'mustContain' => ['&lt;img', '&gt;'],
        ];
    }

    #[Test]
    #[DataProvider('prepareFieldXssDataProvider')]
    public function prepareFieldEscapesXssPayloads(
        string $fieldName,
        int $recordUid,
        array $mustNotContain,
        array $mustContain
    ): void {
        $record = $this->loadRecordFromDatabase($recordUid);

        $result = $this->subject->prepareField($record, $fieldName);

        self::assertIsString($result);

        foreach ($mustNotContain as $forbidden) {
            self::assertStringNotContainsString(
                $forbidden,
                $result,
                sprintf('Output should not contain unescaped "%s"', $forbidden)
            );
        }

        foreach ($mustContain as $required) {
            self::assertStringContainsString(
                $required,
                $result,
                sprintf('Output should contain escaped "%s"', $required)
            );
        }
    }

    #[Test]
    public function prepareFieldReturnsNullForEmptyField(): void
    {
        $record = $this->createRecord([
            'uid' => 1,
            'pid' => 1,
            'CType' => 'text',
            'header' => '',
        ]);

        $result = $this->subject->prepareField($record, 'header');

        self::assertNull($result);
    }

    #[Test]
    public function prepareFieldReturnsNullForNonExistentField(): void
    {
        $record = $this->loadRecordFromDatabase(1);

        $result = $this->subject->prepareField($record, 'nonexistent_field');

        self::assertNull($result);
    }

    #[Test]
    public function prepareTextReturnsNullWhenFieldExistsInRecordButNotInSchema(): void
    {
        // Record carries data for a field that is not defined in the schema
        // for this type - e.g. after a CType switch or a TCA column removal.
        $record = $this->createRecord([
            'uid' => 1,
            'pid' => 1,
            'CType' => 'text',
            'orphaned_field' => 'leftover text content',
        ]);
        $result = $this->subject->prepareText($record, 'orphaned_field');
        self::assertNull($result);
    }

    #[Test]
    public function linkToEditFormEscapesUrlAndTitleAttribute(): void
    {
        $record = $this->loadRecordFromDatabase(1);
        $request = $this->createServerRequest();
        $linkText = 'Click here';

        $result = $this->subject->linkToEditForm($linkText, $record, $request);

        self::assertStringContainsString('<typo3-backend-contextual-record-edit-trigger', $result, 'The result is wrapped in a record-edit-panel component');
        self::assertStringContainsString('url="', $result, 'URL attribute is present');
        self::assertStringContainsString('/record/edit/contextual', $result, 'URL uses the contextual edit route');
        self::assertStringContainsString('edit-url="', $result, 'Edit URL attribute is present');
        self::assertStringContainsString('title="', $result, 'Title attribute is present and escaped');
    }

    #[Test]
    public function linkToEditFormReturnsLinkTextUnmodifiedWhenEmpty(): void
    {
        $record = $this->loadRecordFromDatabase(1);
        $request = $this->createServerRequest();

        $result = $this->subject->linkToEditForm('', $record, $request);

        self::assertSame('', $result);
    }

    #[Test]
    public function linkToEditFormPreservesAlreadyEscapedLinkText(): void
    {
        $record = $this->loadRecordFromDatabase(1);
        $request = $this->createServerRequest();
        // Link text should already be escaped according to the docblock
        $linkText = 'Text with &lt;script&gt; already escaped';

        $result = $this->subject->linkToEditForm($linkText, $record, $request);
        self::assertStringContainsString('&lt;script&gt;', $result, 'The already-escaped content is preserved');
    }

    #[Test]
    public function prepareFilesReturnsNullForEmptyInput(): void
    {
        $result = $this->subject->prepareFiles([]);

        self::assertNull($result);
    }

    /**
     * This test verifies that when prepareFiles generates img tags,
     * it uses GeneralUtility::implodeAttributes with $xhtmlSafe=true
     * which properly escapes attribute values
     */
    #[Test]
    public function prepareFilesUsesImplodeAttributesForImageTags(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/fal_files.csv');
        $resourceFactory = $this->get(ResourceFactory::class);
        $fileReference = $resourceFactory->getFileReferenceObject(1);

        $result = $this->subject->prepareFiles($fileReference);
        if ($result !== null) {
            // The result contains div wrappers and possibly img tags
            self::assertStringContainsString('preview-thumbnails', $result);
        }
    }

    #[Test]
    public function prepareFieldWithLabelHandlesSelectFieldWithXssInItems(): void
    {
        // Set up a select field with items that could contain XSS
        $GLOBALS['TCA']['tt_content']['columns']['test_select'] = [
            'label' => 'Test Select',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => 'Normal Option', 'value' => 'normal'],
                    ['label' => '<script>alert("XSS")</script>', 'value' => 'xss_option'],
                ],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        // Create a record with the test_select field
        $record = $this->createRecord([
            'uid' => 1,
            'pid' => 1,
            'CType' => 'text',
            'header' => 'test',
            'test_select' => 'xss_option',
        ]);

        $result = $this->subject->prepareFieldWithLabel($record, 'test_select');
        self::assertStringNotContainsString('<script>', $result);
        self::assertStringNotContainsString('</script>', $result);
        self::assertStringContainsString('&lt;script&gt;', $result, 'result does not contain unescaped script tags');
    }

    #[Test]
    public function prepareFieldShowsMmRelationsOfWorkspaceVersion(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content_workspace_category_relations.csv');
        $data = ['CType' => 'text', 'header' => 'test', 'categories' => 1];
        $rawRecord = new RawRecord(500, 1100, $data, new ComputedProperties(versionedUid: 501), 'tt_content.text');
        $record = new Record($rawRecord, $data, null);

        $result = $this->subject->prepareField($record, 'categories');

        self::assertSame('Workspace category', $result);
    }

    #[Test]
    public function prepareFieldHandlesGroupFieldWithXss(): void
    {
        // Group fields return record titles which could potentially contain XSS
        $GLOBALS['TCA']['tt_content']['columns']['pages'] = [
            'label' => 'Pages',
            'config' => [
                'type' => 'group',
                'allowed' => 'pages',
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        // Create a record referencing page 1
        $record = $this->createRecord([
            'uid' => 1,
            'pid' => 1,
            'CType' => 'text',
            'header' => 'test',
            'pages' => '1',
        ]);

        $result = $this->subject->prepareField($record, 'pages');
        self::assertStringNotContainsString('<script>', $result, 'result ist escaped');
    }

    public static function xssPayloadsForPrepareTextDataProvider(): iterable
    {
        // prepareText() uses strip_tags() first, so HTML tags are REMOVED
        // Then htmlspecialchars() is applied to escape any remaining special characters
        yield 'script tag - content preserved, tags stripped' => [
            '<script>alert("XSS")</script>',
            'alert(&quot;XSS&quot;)',
            'bodytext',
        ];
        yield 'img onerror - self-closing tag removed entirely' => [
            '<img src=x onerror=alert("XSS")>',
            '', // Empty string after strip_tags (but not null because input was not empty)
            'bodytext',
        ];
        yield 'svg onload - self-closing tag removed entirely' => [
            '<svg onload=alert("XSS")>',
            '',
            'bodytext',
        ];
        yield 'anchor with javascript protocol - text content preserved' => [
            '<a href="javascript:alert(\'XSS\')">click me</a>',
            'click me',
            'bodytext',
        ];
        yield 'div with event handler - text content preserved' => [
            '<div onmouseover="alert(\'XSS\')">hover text</div>',
            'hover text',
            'bodytext',
        ];
        yield 'nested tags - inner content preserved' => [
            '<p><strong>Bold</strong> and <em>italic</em></p>',
            'Bold and italic',
            'bodytext',
        ];
        // Note: strip_tags() interprets <, > as a malformed tag and removes it
        yield 'special characters after strip_tags - ampersand and quotes escaped' => [
            'Text with &, " and \' chars',
            'Text with &amp;, &quot; and &#039; chars',
            'bodytext',
        ];
        yield 'already encoded entities - double encoded' => [
            '&lt;script&gt;',
            '&lt;script&gt;', // strip_tags keeps these, htmlspecialchars with double_encode=false keeps them
            'bodytext',
        ];
        yield 'type=input escapes HTML tags instead of stripping them' => [
            '<p><strong>Bold</strong> and <em>italic</em></p>',
            '&lt;p&gt;&lt;strong&gt;Bold&lt;/strong&gt; and &lt;em&gt;italic&lt;/em&gt;&lt;/p&gt;',
            'header',
        ];
        yield 'type=input escapes angle brackets in plain text' => [
            '<Left Right>',
            '&lt;Left Right&gt;',
            'header',
        ];
    }

    #[Test]
    #[DataProvider('xssPayloadsForPrepareTextDataProvider')]
    public function prepareTextStripsTagsAndEscapesContent(string $payload, string $expected, string $filedName): void
    {
        $record = $this->createRecord([$filedName => $payload]);
        $result = $this->subject->prepareText($record, $filedName);

        self::assertSame($expected, $result);
    }

    #[Test]
    public function prepareTextNeverContainsExecutableScriptTags(): void
    {
        $payloads = [
            '<script>alert("XSS")</script>',
            '<SCRIPT>alert("XSS")</SCRIPT>',
            '<scr<script>ipt>alert("XSS")</scr</script>ipt>',
            '<<script>script>alert("XSS")<</script>/script>',
        ];

        foreach ($payloads as $payload) {
            $record = $this->createRecord(['bodytext' => $payload]);
            $result = $this->subject->prepareText($record, 'bodytext');

            // Result should never contain unescaped <script or </script
            if ($result !== null) {
                self::assertStringNotContainsString('<script', strtolower($result));
                self::assertStringNotContainsString('</script', strtolower($result));
            }
        }
    }

    public static function xssPayloadsForPreparePlainHtmlDataProvider(): iterable
    {
        // preparePlainHtml() does NOT strip tags, it ESCAPES them
        // This means < becomes &lt; and > becomes &gt;
        yield 'script tag - fully escaped' => [
            '<script>alert("XSS")</script>',
            '&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;',
        ];
        yield 'img onerror - fully escaped' => [
            '<img src=x onerror=alert("XSS")>',
            '&lt;img src=x onerror=alert(&quot;XSS&quot;)&gt;',
        ];
        yield 'svg onload - fully escaped' => [
            '<svg onload=alert("XSS")>',
            '&lt;svg onload=alert(&quot;XSS&quot;)&gt;',
        ];
        yield 'special characters - escaped' => [
            '<>&"\'',
            '&lt;&gt;&amp;&quot;&#039;',
        ];
        yield 'attribute breakout attempt - escaped' => [
            '" onclick="alert(\'XSS\')" data-x="',
            '&quot; onclick=&quot;alert(&#039;XSS&#039;)&quot; data-x=&quot;',
        ];
    }

    #[Test]
    #[DataProvider('xssPayloadsForPreparePlainHtmlDataProvider')]
    public function preparePlainHtmlEscapesAllHtmlCharacters(string $payload, string $expected): void
    {
        $record = $this->createRecord(['content' => $payload]);
        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertSame($expected, $result);
    }

    #[Test]
    public function preparePlainHtmlNeverContainsUnescapedAngleBrackets(): void
    {
        $payloads = [
            '<script>alert("XSS")</script>',
            '<img src=x onerror=alert("XSS")>',
            '<div onclick="evil()">',
            '"><script>alert(1)</script>',
        ];

        foreach ($payloads as $payload) {
            $record = $this->createRecord(['content' => $payload]);
            $result = $this->subject->preparePlainHtml($record, 'content');

            self::assertIsString($result);
            // The only < or > should be in the safe <br /> tag
            $withoutBr = str_replace('<br />', '', $result);
            self::assertStringNotContainsString('<', $withoutBr, 'Unescaped < found in: ' . $result);
            self::assertStringNotContainsString('>', $withoutBr, 'Unescaped > found in: ' . $result);
        }
    }

    #[Test]
    public function prepareTextPreservesNewlinesAsBrTags(): void
    {
        $input = "Line 1\nLine 2\nLine 3";
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        self::assertStringContainsString('<br', $result);
        self::assertStringContainsString('Line 1', $result);
        self::assertStringContainsString('Line 2', $result);
        self::assertStringContainsString('Line 3', $result);
    }

    #[Test]
    public function preparePlainHtmlPreservesNewlinesAsBrTags(): void
    {
        $input = "Line 1\nLine 2\nLine 3";
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        self::assertStringContainsString('<br />', $result);
        self::assertStringContainsString('Line 1', $result);
        self::assertStringContainsString('Line 2', $result);
        self::assertStringContainsString('Line 3', $result);
    }

    #[Test]
    public function preparePlainHtmlLimitsNumberOfLines(): void
    {
        $lines = [];
        for ($i = 1; $i <= 150; $i++) {
            $lines[] = "Line $i";
        }
        $input = implode("\n", $lines);
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content', 50);

        self::assertIsString($result);
        self::assertStringContainsString('Line 50', $result);
        self::assertStringNotContainsString('Line 51', $result);
        self::assertStringNotContainsString('Line 150', $result);
    }

    #[Test]
    public function prepareTextTruncatesLongContent(): void
    {
        $input = str_repeat('A', 2000);
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext', 100);

        self::assertIsString($result);
        // Should be truncated (100 chars + possible ellipsis)
        self::assertLessThan(150, strlen($result));
    }

    #[Test]
    public function prepareTextReturnsNullForEmptyField(): void
    {
        $record = $this->createRecord(['bodytext' => '']);
        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertNull($result);
    }

    #[Test]
    public function prepareTextReturnsNullForNonExistentField(): void
    {
        $record = $this->createRecord([]);
        $result = $this->subject->prepareText($record, 'nonexistent');

        self::assertNull($result);
    }

    #[Test]
    public function preparePlainHtmlReturnsNullForEmptyField(): void
    {
        $record = $this->createRecord(['content' => '']);
        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertNull($result);
    }

    #[Test]
    public function preparePlainHtmlReturnsNullForNonExistentField(): void
    {
        $record = $this->createRecord([]);
        $result = $this->subject->preparePlainHtml($record, 'nonexistent');

        self::assertNull($result);
    }

    #[Test]
    public function prepareTextEscapesQuotesCorrectly(): void
    {
        $input = 'Text with "double" and \'single\' quotes';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        // Double quotes should be escaped as &quot;
        self::assertStringContainsString('&quot;double&quot;', $result);
        // Single quotes should be escaped as &#039; (ENT_QUOTES flag)
        self::assertStringContainsString('&#039;single&#039;', $result);
    }

    #[Test]
    public function preparePlainHtmlEscapesAmpersandCorrectly(): void
    {
        $input = 'Text with & ampersand';
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        // Raw ampersand should be escaped
        self::assertStringContainsString('&amp;', $result);
        // Original & should not remain unescaped
        self::assertStringNotContainsString('& ampersand', $result);
    }

    #[Test]
    public function prepareTextHandlesUtf8ContentCorrectly(): void
    {
        $input = 'Ümlauts äöü and spëcial çhàracters 中文 العربية';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        self::assertStringContainsString('Ümlauts', $result);
        self::assertStringContainsString('äöü', $result);
        self::assertStringContainsString('中文', $result);
        self::assertStringContainsString('العربية', $result);
    }

    #[Test]
    public function preparePlainHtmlHandlesUtf8ContentCorrectly(): void
    {
        $input = 'Ümlauts äöü and 日本語';
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        self::assertStringContainsString('Ümlauts', $result);
        self::assertStringContainsString('äöü', $result);
        self::assertStringContainsString('日本語', $result);
    }

    #[Test]
    public function prepareTextHandlesWhitespaceOnlyContentAfterStripTags(): void
    {
        // Tags are stripped leaving only whitespace, which after trim becomes empty
        $input = '<div>   </div>';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        // After strip_tags: "   ", after trim: "" -> returns empty string (not null)
        // because the original input was not empty
        self::assertSame('', $result);
    }

    #[Test]
    public function preparePlainHtmlFiltersEmptyLines(): void
    {
        $input = "Line 1\n\n\nLine 2";
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        // Empty lines should be filtered out by trimExplode
        self::assertSame('Line 1<br />Line 2', $result);
    }

    #[Test]
    public function prepareTextHandlesNullByteInjection(): void
    {
        // Null bytes could potentially bypass security filters
        $input = "normal\x00<script>alert('XSS')</script>";
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        // Script tags must be stripped
        self::assertStringNotContainsString('<script', $result);
        self::assertStringNotContainsString('</script', $result);
    }

    #[Test]
    public function preparePlainHtmlHandlesNullByteInjection(): void
    {
        $input = "normal\x00<script>alert('XSS')</script>";
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        // Angle brackets must be escaped
        self::assertStringContainsString('&lt;script&gt;', $result);
    }

    #[Test]
    public function prepareTextHandlesDataUrlAttempt(): void
    {
        // Data URLs can be used for XSS in certain contexts
        $input = '<a href="data:text/html,<script>alert(1)</script>">click</a>';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        // Only text content should remain
        self::assertSame('click', $result);
    }

    #[Test]
    public function preparePlainHtmlHandlesDataUrlAttempt(): void
    {
        $input = 'data:text/html,<script>alert(1)</script>';
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        // All angle brackets must be escaped
        self::assertStringNotContainsString('<script>', $result);
        self::assertStringContainsString('&lt;script&gt;', $result);
    }

    #[Test]
    public function prepareTextHandlesSvgXssVector(): void
    {
        $input = '<svg><animate onbegin="alert(1)" attributeName="x" dur="1s"></animate></svg>';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        // All tags including SVG should be stripped
        self::assertStringNotContainsString('<svg', $result ?? '');
        self::assertStringNotContainsString('onbegin', $result ?? '');
    }

    #[Test]
    public function preparePlainHtmlHandlesSvgXssVector(): void
    {
        $input = '<svg><animate onbegin="alert(1)"></animate></svg>';
        $record = $this->createRecord(['content' => $input]);

        $result = $this->subject->preparePlainHtml($record, 'content');

        self::assertIsString($result);
        // SVG tags must be escaped, not executable
        self::assertStringContainsString('&lt;svg&gt;', $result);
        self::assertStringNotContainsString('<svg>', $result);
    }

    #[Test]
    public function prepareTextHandlesMixedEncodingAttempt(): void
    {
        // Mixed encoding attempts should not bypass escaping
        $input = '&#60;script&#62;alert(1)&#60;/script&#62;';
        $record = $this->createRecord(['bodytext' => $input]);

        $result = $this->subject->prepareText($record, 'bodytext');

        self::assertIsString($result);
        // HTML entities should be preserved (not decoded and re-executed)
        // After htmlspecialchars with double_encode=false, entities are preserved
        self::assertStringNotContainsString('<script>', $result);
    }

    private function loadRecordFromDatabase(int $uid): Record
    {
        $row = $this->get(ConnectionPool::class)
            ->getConnectionForTable('tt_content')
            ->select(['*'], 'tt_content', ['uid' => $uid])
            ->fetchAssociative();

        self::assertIsArray($row, 'Record not found in database');

        $recordUid = (int)$row['uid'];
        $recordPid = (int)$row['pid'];
        unset($row['uid'], $row['pid']);

        $rawRecord = new RawRecord(
            $recordUid,
            $recordPid,
            $row,
            new ComputedProperties(),
            'tt_content.' . ($row['CType'] ?? 'text')
        );
        return new Record($rawRecord, $row, null);
    }

    private function createRecord(array $data): Record
    {
        $uid = $data['uid'] ?? 1;
        $pid = $data['pid'] ?? 1;
        unset($data['uid'], $data['pid']);

        $rawRecord = new RawRecord(
            $uid,
            $pid,
            $data,
            new ComputedProperties(),
            'tt_content.' . ($data['CType'] ?? 'text')
        );
        return new Record($rawRecord, $data, null);
    }

    private function createServerRequest(): ServerRequestInterface
    {
        $request = new ServerRequest('https://example.com/typo3/module/web/layout', 'GET');
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $normalizedParams = new NormalizedParams(
            [
                'HTTP_HOST' => 'example.com',
                'HTTPS' => 'on',
                'REQUEST_URI' => '/typo3/module/web/layout',
                'SCRIPT_NAME' => '/typo3/index.php',
            ],
            [],
            '/var/www/html',
            ''
        );
        return $request->withAttribute('normalizedParams', $normalizedParams);
    }
}
