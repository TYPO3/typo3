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

namespace TYPO3\CMS\Extbase\Tests\Functional\Mvc\Web\Routing;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Extbase\Tests\Fixture\EntityFixture;
use TYPO3\CMS\Extbase\Tests\Fixture\StringBackedEnum;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UriBuilderTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'Default', 'locale' => 'en_US.UTF-8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF-8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../Routing/DataSet/pages.csv');
        $this->writeSiteConfiguration(
            'uri-builder-test',
            $this->buildSiteConfiguration(1, 'http://127.0.0.1/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ]
        );
        GeneralUtility::flushInternalRuntimeCaches();
    }

    protected function tearDown(): void
    {
        GeneralUtility::resetSingletonInstances([]);
        GeneralUtility::flushInternalRuntimeCaches();
        parent::tearDown();
    }

    /**
     * The reserved typolink key "id" is not rejected as an argument name; typolink ignores it,
     * so the URL stays the plain page URL.
     */
    #[Test]
    public function frontendArgumentIdIsDropped(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setArguments(['id' => 5]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact', $url);
    }

    /**
     * The reserved typolink key "type" is a valid argument name and ends up in the query string.
     */
    #[Test]
    public function frontendArgumentTypeIsRendered(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setArguments(['type' => 7]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact?type=7', $url);
    }

    /**
     * The reserved typolink key "L" is a valid argument name and selects the language of the generated URL.
     */
    #[Test]
    public function frontendArgumentLIsRendered(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(1);
        $subject->setArguments(['L' => 1]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/de/', $url);
    }

    /**
     * The reserved typolink key "no_cache" is a valid argument name and ends up in the query string.
     */
    #[Test]
    public function frontendArgumentNoCacheIsRendered(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setArguments(['no_cache' => 1]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact?no_cache=1', $url);
    }

    /**
     * An absolute frontend URI without an explicit scheme takes the scheme from the site base, not from the
     * request: a request over http to a site with an https base renders an https URL.
     */
    #[Test]
    public function absoluteFrontendUriTakesSchemeFromSiteBaseHttps(): void
    {
        // Given
        $this->writeSiteConfiguration(
            'uri-builder-test',
            $this->buildSiteConfiguration(1, 'https://127.0.0.1/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ]
        );
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setCreateAbsoluteUri(true);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('https://127.0.0.1/contact', $url);
    }

    /**
     * An absolute frontend URI without an explicit scheme takes the scheme from the site base, not from the
     * request: a request over https to a site with an http base renders an http URL.
     */
    #[Test]
    public function absoluteFrontendUriTakesSchemeFromSiteBaseHttp(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('https://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setCreateAbsoluteUri(true);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('http://127.0.0.1/contact', $url);
    }

    /**
     * Building a frontend URI without a ContentObjectRenderer on the request fails with the dedicated
     * exception, before anything else about the request is looked at.
     */
    #[Test]
    public function frontendWithoutContentObjectRendererThrows(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);

        // Then
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1779442754);
        $this->expectExceptionMessage('Extbase UriBuilder needs a ContentObjectRenderer on its request');

        // When
        $subject->build();
    }

    /**
     * An explicit "id" argument wins over the "id" of the current query when the query string is added.
     */
    #[Test]
    public function backendAddQueryStringKeepsExplicitIdArgument(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withQueryParams(['id' => 7])
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);
        $subject->setArguments(['id' => 42]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?id=42', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * Without an "id" argument the "id" of the current query is kept when the query string is added.
     */
    #[Test]
    public function backendAddQueryStringKeepsIdFromQuery(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withQueryParams(['id' => 7])
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?id=7', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * Without addQueryString the "id" of the parsed body takes precedence over the "id" of the query.
     */
    #[Test]
    public function backendIdFromParsedBodyWinsOverIdFromQuery(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'POST')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withParsedBody(['id' => 11])
                ->withQueryParams(['id' => 7])
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?id=11', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * An "id" argument with the value null removes the "id" of the current request from the backend URI,
     * with and without addQueryString.
     */
    #[Test]
    public function backendNullIdArgumentRemovesIdOfCurrentRequest(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withQueryParams(['id' => 7, 'foo' => 'bar'])
        );
        $withoutQueryString = $this->get(UriBuilder::class);
        $withoutQueryString->setRequest($request);
        $withoutQueryString->setArguments(['id' => null]);
        $withQueryString = $this->get(UriBuilder::class);
        $withQueryString->setRequest($request);
        $withQueryString->setAddQueryString(true);
        $withQueryString->setArguments(['id' => null]);

        // When
        $urlWithoutQueryString = $withoutQueryString->build();
        $urlWithQueryString = $withQueryString->build();

        // Then
        self::assertSame('/typo3/main', preg_replace('/\?token=[^&]*$/', '', $urlWithoutQueryString));
        self::assertSame('/typo3/main?foo=bar', preg_replace('/token=[^&]*&?/', '', $urlWithQueryString));
    }

    /**
     * An "id" argument that is an array is passed on to the backend URI like any other argument.
     */
    #[Test]
    public function backendArrayIdArgumentIsPassedOn(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setArguments(['id' => ['a' => 1]]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?id%5Ba%5D=1', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * With addQueryString the last arguments of a backend URI contain the arguments of the current query.
     */
    #[Test]
    public function backendLastArgumentsContainArgumentsOfCurrentQuery(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withQueryParams(['id' => 7, 'foo' => 'bar', 'excluded' => 'yes'])
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);
        $subject->setArgumentsToBeExcludedFromQueryString(['excluded']);
        $subject->setArguments(['baz' => 'qux']);

        // When
        $subject->build();

        // Then
        self::assertSame(
            ['id' => 7, 'foo' => 'bar', 'route' => 'main', 'baz' => 'qux'],
            $subject->getLastArguments()
        );
    }

    /**
     * Frontend arguments with a dot in a top-level key and arguments with a null value are rendered the way
     * typolink renders its query parameter array: the null argument is left out.
     */
    #[Test]
    public function frontendArgumentsWithDotInKeyAndNullValueAreRendered(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setArguments(['a.b' => 'x', 'c' => null, 'd' => 'y']);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact?a_b=x&d=y&cHash=282c28200ae16224508f1e92be85f233af40ec03b142277e3c4183fab1e45262', $url);
    }

    /**
     * A null argument overrides a parameter that is added from the current route arguments by addQueryString:
     * the parameter is removed from the generated URL.
     */
    #[Test]
    public function frontendNullArgumentOverridesRouteArgumentAddedByAddQueryString(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('routing', new PageArguments(2, '0', ['foo' => '1']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setAddQueryString(true);
        $subject->setArguments(['foo' => null]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact', $url);
    }

    /**
     * The value "__UNSET" of a backend argument is passed on like any other value.
     */
    #[Test]
    public function backendArgumentWithUnsetMarkerValue(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setArguments(['foo' => '__UNSET']);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?foo=__UNSET', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * The options noCache, linkAccessRestrictedPages and section are applied to the frontend URI.
     */
    #[Test]
    public function frontendNoCacheAccessRestrictedPagesAndSectionAreApplied(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(4);
        $subject->setLinkAccessRestrictedPages(true);
        $subject->setNoCache(true);
        $subject->setSection('some-section');

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/restricted?no_cache=1#some-section', $url);
    }

    /**
     * Without a target page the frontend URI is built for the page of the current request.
     */
    #[Test]
    public function frontendWithoutTargetPageUsesCurrentPage(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $pageInformation = new PageInformation();
        $pageInformation->setId(2);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('frontend.page.information', $pageInformation)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/contact', $url);
    }

    /**
     * Without a target page and without page information on the request the frontend URI is built for an
     * empty page parameter, as before.
     */
    #[Test]
    public function frontendWithoutTargetPageAndWithoutPageInformation(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('', $url);
    }

    /**
     * Enums, Stringable objects and entities are converted to scalar values in the arguments of a frontend URI.
     */
    #[Test]
    public function frontendArgumentsConvertEnumsStringablesAndEntities(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'string-from-stringable';
            }
        };
        $entity = new EntityFixture();
        $entity->uid = 5;
        $subject->setArguments(['prefix' => ['enum' => StringBackedEnum::FirstCase, 'stringable' => $stringable, 'entity' => $entity]]);

        // When
        $url = $subject->build();

        // Then
        self::assertStringStartsWith('/contact?prefix%5Bentity%5D=5&prefix%5Benum%5D=first&prefix%5Bstringable%5D=string-from-stringable&cHash=', $url);
    }

    /**
     * The values false, "false", 0 and "0" of addQueryString do not add the current route arguments.
     */
    #[Test]
    public function frontendAddQueryStringWithFalsyValuesAddsNoArguments(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('routing', new PageArguments(2, '0', ['foo' => '1'], [], ['bar' => '2']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);

        // When
        $urls = [];
        foreach ([false, 'false', 0, '0'] as $addQueryString) {
            $subject->setAddQueryString($addQueryString);
            $urls[] = $subject->build();
        }

        // Then
        self::assertSame(['/contact', '/contact', '/contact', '/contact'], $urls);
    }

    /**
     * The values true, "true", 1 and "1" of addQueryString add the routed arguments of the current request.
     */
    #[Test]
    public function frontendAddQueryStringWithTruthyValuesAddsRoutedArguments(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('routing', new PageArguments(2, '0', ['foo' => '1'], [], ['bar' => '2']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);

        // When
        $urls = [];
        foreach ([true, 'true', 1, '1'] as $addQueryString) {
            $subject->setAddQueryString($addQueryString);
            $urls[] = $subject->build();
        }

        // Then
        foreach ($urls as $url) {
            self::assertStringStartsWith('/contact?foo=1&cHash=', $url);
        }
    }

    /**
     * The value "untrusted" of addQueryString also adds the arguments that are not part of the route.
     */
    #[Test]
    public function frontendAddQueryStringUntrustedAddsUnroutedArguments(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('routing', new PageArguments(2, '0', ['foo' => '1'], [], ['bar' => '2']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setAddQueryString('untrusted');

        // When
        $url = $subject->build();

        // Then
        self::assertStringStartsWith('/contact?bar=2&foo=1&cHash=', $url);
    }

    /**
     * A subclass with an own constructor calls parent::__construct() with the ExtensionService only, as
     * the constructor looked before the URI building moved into services. Frontend URIs are still built.
     */
    #[Test]
    public function frontendUriIsBuiltWhenConstructedWithExtensionServiceOnly(): void
    {
        // Given
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('site', $site)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $currentContentObject = $this->get(ContentObjectRenderer::class);
        $currentContentObject->setRequest($request);
        $request = $request->withAttribute('currentContentObject', $currentContentObject);
        $subject = new UriBuilder($this->get(ExtensionService::class));
        $subject->setRequest($request);
        $subject->setTargetPageUid(2);
        $subject->setArguments(['foo' => 'bar']);

        // When
        $url = $subject->build();

        // Then
        self::assertStringStartsWith('/contact?foo=bar&cHash=', $url);
    }

    /**
     * A subclass with an own constructor calls parent::__construct() with the ExtensionService only, as
     * the constructor looked before the URI building moved into services. Backend URIs are still built.
     */
    #[Test]
    public function backendUriIsBuiltWhenConstructedWithExtensionServiceOnly(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $subject = new UriBuilder($this->get(ExtensionService::class));
        $subject->setRequest($request);
        $subject->setArguments(['id' => 3]);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('/typo3/main?id=3', preg_replace('/token=[^&]*&?/', '', $url));
    }

    /**
     * A backend route identifier that does not exist yields an empty URL. A section is still appended.
     */
    #[Test]
    public function backendUnknownRouteYieldsEmptyUrlAndKeepsSection(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $withoutSection = $this->get(UriBuilder::class);
        $withoutSection->setRequest($request);
        $withoutSection->setArguments(['route' => 'does_not_exist']);
        $withSection = $this->get(UriBuilder::class);
        $withSection->setRequest($request);
        $withSection->setArguments(['route' => 'does_not_exist']);
        $withSection->setSection('section');

        // When
        $urlWithoutSection = $withoutSection->build();
        $urlWithSection = $withSection->build();

        // Then
        self::assertSame('', $urlWithoutSection);
        self::assertSame('#section', $urlWithSection);
    }

    /**
     * The route argument is a route identifier. A route path such as "/main" is not resolved to the route,
     * the URL stays empty.
     */
    #[Test]
    public function backendRoutePathAsRouteArgumentYieldsEmptyUrl(): void
    {
        // Given
        $request = new Request(
            new ServerRequest(new Uri('http://127.0.0.1/typo3/main'), 'GET')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/main', ['_identifier' => 'main']))
                ->withAttribute('extbase', new ExtbaseRequestParameters())
        );
        $subject = $this->get(UriBuilder::class);
        $subject->setRequest($request);
        $subject->setArguments(['route' => '/main']);

        // When
        $url = $subject->build();

        // Then
        self::assertSame('', $url);
    }
}
