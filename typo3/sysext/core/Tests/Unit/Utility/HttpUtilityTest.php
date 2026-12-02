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

namespace TYPO3\CMS\Core\Tests\Unit\Utility;

use GuzzleHttp\Psr7\Uri as GuzzleUri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Testcase for class \TYPO3\CMS\Core\Utility\HttpUtility
 */
final class HttpUtilityTest extends UnitTestCase
{
    #[DataProvider('isUrlBuiltCorrectlyDataProvider')]
    #[Test]
    public function isUrlBuiltCorrectly(array $urlParts, string $expected): void
    {
        $url = HttpUtility::buildUrl($urlParts);
        self::assertEquals($expected, $url);
    }

    public static function isUrlBuiltCorrectlyDataProvider(): array
    {
        return [
            'rebuild url without scheme' => [
                parse_url('typo3.org/path/index.php'),
                'typo3.org/path/index.php',
            ],
            'rebuild url with scheme' => [
                parse_url('http://typo3.org/path/index.php'),
                'http://typo3.org/path/index.php',
            ],
            'rebuild url with all properties' => [
                parse_url('http://editor:secret@typo3.org:8080/path/index.php?query=data#fragment'),
                'http://editor:secret@typo3.org:8080/path/index.php?query=data#fragment',
            ],
            'url without username, but password' => [
                [
                    'scheme' => 'http',
                    'pass' => 'secrept',
                    'host' => 'typo3.org',
                ],
                'http://typo3.org',
            ],
        ];
    }

    /**
     * Data provider for buildQueryString
     */
    public static function queryStringDataProvider(): array
    {
        $valueArray = ['one' => '√', 'two' => 2];

        return [
            'Empty input' => ['foo', [], ''],
            'String parameters' => ['foo', $valueArray, 'foo%5Bone%5D=%E2%88%9A&foo%5Btwo%5D=2'],
            'Nested array parameters' => ['foo', [$valueArray], 'foo%5B0%5D%5Bone%5D=%E2%88%9A&foo%5B0%5D%5Btwo%5D=2'],
            'Keep blank parameters' => ['foo', ['one' => '√', ''], 'foo%5Bone%5D=%E2%88%9A&foo%5B0%5D='],
        ];
    }

    #[DataProvider('queryStringDataProvider')]
    #[Test]
    public function buildQueryStringBuildsValidParameterString(string $name, array $input, string $expected): void
    {
        if ($name === '') {
            self::assertSame($expected, HttpUtility::buildQueryString($input));
        } else {
            self::assertSame($expected, HttpUtility::buildQueryString([$name => $input]));
        }
    }

    #[Test]
    public function buildQueryStringCanSkipEmptyParameters(): void
    {
        $input = ['one' => '√', ''];
        $expected = 'foo%5Bone%5D=%E2%88%9A';
        self::assertSame($expected, HttpUtility::buildQueryString(['foo' => $input], '', true));
    }

    #[Test]
    public function buildQueryStringCanUrlEncodeKeyNames(): void
    {
        $input = ['one' => '√', ''];
        $expected = 'foo%5Bone%5D=%E2%88%9A&foo%5B0%5D=';
        self::assertSame($expected, HttpUtility::buildQueryString(['foo' => $input]));
    }

    #[Test]
    public function buildQueryStringCanUrlEncodeKeyNamesMultidimensional(): void
    {
        $input = ['one' => ['two' => ['three' => '√']], ''];
        $expected = 'foo%5Bone%5D%5Btwo%5D%5Bthree%5D=%E2%88%9A&foo%5B0%5D=';
        self::assertSame($expected, HttpUtility::buildQueryString(['foo' => $input]));
    }

    #[Test]
    public function buildQueryStringSkipsLeadingCharacterOnEmptyParameters(): void
    {
        $input = [];
        $expected = '';
        self::assertSame($expected, HttpUtility::buildQueryString($input, '?', true));
    }

    #[Test]
    public function buildQueryStringSkipsLeadingCharacterOnCleanedEmptyParameters(): void
    {
        $input = ['one' => ''];
        $expected = '';
        self::assertSame($expected, HttpUtility::buildQueryString(['foo' => $input], '?', true));
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function uriWithoutQueryParameterDataProvider(): \Generator
    {
        yield 'every other pair stays as it is written, empty ones included' => [
            'https://acme.com/p?q=a+b&&p=a%2Bb&tag=1&tag[]=2&preview_key=x&flag#top',
            'https://acme.com/p?q=a+b&&p=a%2Bb&tag=1&tag[]=2&flag#top',
        ];
        yield 'the name and every index of it are removed' => [
            '/p?a=1&preview_key=x&preview_key[]=y&preview_key[a][b]=z&preview_key%5B%5D=w&preview_k%65y=v',
            '/p?a=1',
        ];
        yield 'a name that PHP decodes to the name is removed' => [
            '/p?a=1&%20preview_key=x&+preview_key=y&preview_key%00x=z',
            '/p?a=1',
        ];
        yield 'a name that PHP reads with "_" is removed' => [
            '/p?a=1&preview.key=x&preview+key=y&preview%20key[]=z&preview[key=w',
            '/p?a=1',
        ];
        yield 'a name with an index and text after it is removed' => [
            '/p?a=1&preview_key[a]x=y',
            '/p?a=1',
        ];
        yield 'names that PHP reads as other names stay' => [
            '/p?preview_key_x=1&xpreview_key=2&preview_key[=3&previewkey=4&preview_key]=5&[preview_key]=6&preview[key]=7',
            '/p?preview_key_x=1&xpreview_key=2&preview_key[=3&previewkey=4&preview_key]=5&[preview_key]=6&preview[key]=7',
        ];
        yield 'the name is case sensitive' => [
            '/p?Preview_Key=1',
            '/p?Preview_Key=1',
        ];
        yield 'a nested parameter of another name stays' => [
            '/p?tx_news[preview_key]=1&preview_key=x',
            '/p?tx_news[preview_key]=1',
        ];
        yield 'values with "=" and an encoded "&" stay' => [
            '/p?a=b=c&s=x%26y&preview_key=1',
            '/p?a=b=c&s=x%26y',
        ];
        yield 'empty pairs stay when nothing else is left' => [
            '/p?&&preview_key=x',
            '/p?&',
        ];
        yield 'a pair that comes first and starts with "?" keeps its name' => [
            '/p?preview_key=x&?id=5',
            '/p?%3Fid=5',
        ];
        yield 'the query goes when nothing is left' => [
            '/p?preview_key=x&preview_key[]=y#top',
            '/p#top',
        ];
        yield 'a URI without query stays' => [
            '//acme.com/p',
            '//acme.com/p',
        ];
        yield 'a "?" in the fragment stays' => [
            '/p#section?preview_key=x',
            '/p#section?preview_key=x',
        ];
    }

    #[DataProvider('uriWithoutQueryParameterDataProvider')]
    #[Test]
    public function withoutQueryParametersRemovesThePairsPhpReadsAsTheParameter(string $uri, string $expected): void
    {
        self::assertSame((string)new Uri($expected), (string)HttpUtility::withoutQueryParameters(new Uri($uri), 'preview_key'));
    }

    #[Test]
    public function withoutQueryParametersRemovesSeveralParameters(): void
    {
        $uri = new Uri('/p?a=1&columnsOnly[tt_content][0]=header&token=x&b=2');

        self::assertSame('/p?a=1&b=2', (string)HttpUtility::withoutQueryParameters($uri, 'columnsOnly', 'token'));
    }

    #[Test]
    public function withoutQueryParametersReturnsAnUnchangedUriAsItIs(): void
    {
        $uri = new Uri('https://acme.com/p?a=1&preview_key_x=2#top');

        self::assertSame($uri, HttpUtility::withoutQueryParameters($uri, 'preview_key'));
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function uriWithQueryParameterDataProvider(): \Generator
    {
        yield 'the first pair that PHP reads as the name is replaced, the others are removed' => [
            '/p?preview_key=a&q=1&preview_key[]=b&preview.key=c',
            '/p?preview_key=new&q=1',
        ];
        yield 'every other pair stays' => [
            'https://acme.com/p?utm.source=x&id=1&id=2&flag&q=a+b&sig=ab%2bcd&preview_key=old#top',
            'https://acme.com/p?utm.source=x&id=1&id=2&flag&q=a+b&sig=ab%2bcd&preview_key=new#top',
        ];
        yield 'brackets and a pipe stay' => [
            '/p?items[]=1&a|b=2',
            '/p?items[]=1&a|b=2&preview_key=new',
        ];
        yield 'a URI without query gets one' => [
            '//acme.com/p#top',
            '//acme.com/p?preview_key=new#top',
        ];
        yield 'a relative URI' => [
            '/news/article?page=2',
            '/news/article?page=2&preview_key=new',
        ];
        yield 'a "?" in the fragment stays' => [
            '/p#section?preview_key=x',
            '/p?preview_key=new#section?preview_key=x',
        ];
    }

    #[DataProvider('uriWithQueryParameterDataProvider')]
    #[Test]
    public function withQueryParameterReplacesTheParameter(string $uri, string $expected): void
    {
        self::assertSame((string)new Uri($expected), (string)HttpUtility::withQueryParameter(new Uri($uri), 'preview_key', 'new'));
    }

    #[Test]
    public function withQueryParameterEncodesTheNameAndTheValue(): void
    {
        self::assertSame('/p?preview_key=a%20b%26c%2Bd%3De', (string)HttpUtility::withQueryParameter(new Uri('/p'), 'preview_key', 'a b&c+d=e'));
        self::assertSame('/p?preview_key=', (string)HttpUtility::withQueryParameter(new Uri('/p'), 'preview_key', ''));
        self::assertSame('/p?a%2Bb%23c%26d=x%23y', (string)HttpUtility::withQueryParameter(new Uri('/p'), 'a+b#c&d', 'x#y'));
        self::assertSame('/p?tag%5B%5D=1', (string)HttpUtility::withQueryParameter(new Uri('/p'), 'tag[]', '1'));
    }

    #[Test]
    public function queryParameterChangesKeepTheClassAndTheOtherPartsOfTheUri(): void
    {
        $uri = new GuzzleUri('https://user@acme.com:8080/p?q=a+b&ADMCMD_prev=keyword&tag=1#top');

        $result = HttpUtility::withQueryParameter($uri, 'ADMCMD_prev', 'LOGOUT');

        self::assertInstanceOf(GuzzleUri::class, $result);
        self::assertSame('https://user@acme.com:8080/p?q=a+b&ADMCMD_prev=LOGOUT&tag=1#top', (string)$result);
        self::assertSame('https://user@acme.com:8080/p?q=a+b&tag=1#top', (string)HttpUtility::withoutQueryParameters($uri, 'ADMCMD_prev'));
    }

    /**
     * @return \Generator<string, array{string, string, string}>
     */
    public static function uriWithoutNestedQueryParameterDataProvider(): \Generator
    {
        yield 'an entry is removed with the entries below it, other entries stay' => [
            '/p?tx_news[id]=1&tx_news[action]=show&tx_news[id][x]=2&tx_news%5Bid%5D=3&tx_news[idx]=4&tx_news[ id]=5&tx_news=6',
            'tx_news[id]',
            '/p?tx_news[action]=show&tx_news[idx]=4&tx_news[ id]=5&tx_news=6',
        ];
        yield 'a list entry is removed as it is written' => [
            '/p?tag[]=1&tag%5B%5D=2&tag[ ]=3&tag[0]=4&tag=5&tag[][a]=6',
            'tag[]',
            '/p?tag[ ]=3&tag[0]=4&tag=5',
        ];
        yield 'an index is removed as it is written' => [
            '/p?tag[]=1&tag[0]=2&tag[00]=3',
            'tag[0]',
            '/p?tag[]=1&tag[00]=3',
        ];
        yield 'a name is read as PHP reads it' => [
            '/p?filter_color=1&filter.color=2&filter+color=3&filter[color=4&filter[color]=5',
            'filter.color',
            '/p?filter[color]=5',
        ];
        yield 'a name that PHP does not read removes nothing' => [
            '/p?a=1&[a]=2',
            '[a]',
            '/p?a=1&[a]=2',
        ];
    }

    #[DataProvider('uriWithoutNestedQueryParameterDataProvider')]
    #[Test]
    public function withoutQueryParametersRemovesAnEntryAsPhpReadsIt(string $uri, string $name, string $expected): void
    {
        self::assertSame((string)new Uri($expected), (string)HttpUtility::withoutQueryParameters(new Uri($uri), $name));
    }

    /**
     * @return \Generator<string, array{string, string, array<array-key, mixed>}>
     */
    public static function listEntryDataProvider(): \Generator
    {
        yield 'a new entry is appended to a list with indices' => [
            '/p?tag[0]=5&tag[1]=6',
            'tag[]',
            ['tag' => ['5', '6', '1']],
        ];
        yield 'a new entry is appended to a list without indices' => [
            '/p?tag[]=5&tag[]=6',
            'tag[]',
            ['tag' => ['5', '6', '1']],
        ];
        yield 'an entry with an index is replaced' => [
            '/p?tag[0]=5&tag[1]=6',
            'tag[0]',
            ['tag' => ['1', '6']],
        ];
    }

    #[DataProvider('listEntryDataProvider')]
    #[Test]
    public function withQueryParameterSetsAListEntryAsPhpReadsIt(string $uri, string $name, array $expected): void
    {
        parse_str(HttpUtility::withQueryParameter(new Uri($uri), $name, '1')->getQuery(), $parameters);

        self::assertSame($expected, $parameters);
    }

    #[Test]
    public function withQueryParameterReplacesAnEntry(): void
    {
        $uri = new Uri('/p?tx_news[id]=1&tx_news[action]=show');

        self::assertSame('/p?tx_news%5Bid%5D=3&tx_news%5Baction%5D=show', (string)HttpUtility::withQueryParameter($uri, 'tx_news[id]', '3'));
    }

    #[Test]
    public function withQueryParameterRemovesTheParameterForANullValue(): void
    {
        $uri = new Uri('/p?tx_news[id]=1&q=a+b&tx_news[action]=show');

        self::assertSame('/p?q=a+b', (string)HttpUtility::withQueryParameter($uri, 'tx_news', null));
        self::assertSame($uri, HttpUtility::withQueryParameter($uri, 'preview_key', null));
    }

    #[Test]
    public function withQueryParameterRejectsANameThatPhpDoesNotRead(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797002294);

        HttpUtility::withQueryParameter(new Uri('/p?a=1'), '[a]', 'x');
    }

    #[Test]
    public function withQueryParameterRejectsAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797002294);

        HttpUtility::withQueryParameter(new Uri('/p?a=1'), '', 'x');
    }

    #[Test]
    public function withoutQueryParametersRemovesNothingForAnEmptyName(): void
    {
        $uri = new Uri('/p?a=1&&=2');

        self::assertSame($uri, HttpUtility::withoutQueryParameters($uri, ''));
    }
}
