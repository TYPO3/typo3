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

namespace TYPO3\CMS\Extbase\Tests\Functional\Routing;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\ServerRequestFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Routing\DomainObjectArgumentsConverter;
use TYPO3\CMS\Extbase\Routing\FrontendLinkTarget;
use TYPO3\CMS\Extbase\Routing\FrontendUriGenerator;
use TYPO3\CMS\Extbase\Routing\FrontendUriGeneratorOptions;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Extbase\Tests\Fixture\EntityFixture;
use TYPO3\CMS\Extbase\Tests\Fixture\StringBackedEnum;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FrontendUriGeneratorTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const HOST = '127.0.0.1';

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'Default', 'locale' => 'en_US.UTF-8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF-8'],
    ];

    private FrontendUriGenerator $frontendUriGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        // First, some page records are needed to be able to link to in the tests
        $this->importCSVDataSet(__DIR__ . '/DataSet/pages.csv');

        // Next, a real site configuration is needed to allow the underlying core routing mechanism to build uris.
        $this->writeSiteConfiguration(
            'frontend-uri-builder-test',
            $this->buildSiteConfiguration(1, (string)new Uri()->withScheme('http')->withHost(self::HOST)),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ]
        );
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);

        // Flushing the internal cache of env variables to be able to override $_SERVER['QUERY_STRING'] with a fresh value
        GeneralUtility::flushInternalRuntimeCaches();

        // These variables need to be set to make ServerRequestFactory::fromGlobals() build a correct ServerRequest with
        // a non malformed uri "http:///bin/phpunit".
        $_SERVER['HTTP_HOST'] = self::HOST;
        $_SERVER['REQUEST_URI'] = '/';
        // The ServerRequest has to be created with the site attribute to fake that uris are built from within the same
        // site. This is necessary to get relative url's and to be able to test the generation of absolute urls to pages
        // within the same site.
        $GLOBALS['TYPO3_REQUEST'] = (ServerRequestFactory::fromGlobals())
            ->withAttribute('site', $site)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);

        $extensionServiceStub = self::createStub(ExtensionService::class);
        $extensionServiceStub->method('getTargetPageTypeByFormat')
            ->willReturnMap([
                ['SomeExtensionName', 'txt', 1],
            ]);

        $this->frontendUriGenerator = new FrontendUriGenerator(
            new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')),
            $extensionServiceStub,
            $this->get(LinkFactoryInterface::class),
        );
    }

    protected function tearDown(): void
    {
        // reset global variables polluted by this test
        unset($_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'], $_SERVER['QUERY_STRING'], $GLOBALS['TYPO3_REQUEST']);
        GeneralUtility::resetSingletonInstances([]);
        GeneralUtility::flushInternalRuntimeCaches();
        parent::tearDown();
    }

    #[Test]
    public function rootPage(): void
    {
        self::assertSame(
            '/',
            (string)$this->buildUri(
                new FrontendLinkTarget(1),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function subPage(): void
    {
        self::assertSame(
            '/contact',
            (string)$this->buildUri(
                new FrontendLinkTarget(2),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function withPageType(): void
    {
        self::assertSame(
            '/?type=1',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withPageType(1),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function withFormat(): void
    {
        self::assertSame(
            '/?type=1',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withFormat('txt'),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions(),
                'SomeExtensionName'
            )
        );
    }

    #[Test]
    public function withLanguage(): void
    {
        self::assertSame(
            '/de/',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withLanguage(1),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function withArguments(): void
    {
        self::assertStringStartsWith(
            '/?foo=bar&cHash=',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withArgument('foo', 'bar'),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    /**
     * Enums, Stringable objects and entities are converted to scalar values before they are rendered.
     */
    #[Test]
    public function withArgumentsConvertsEnumsStringablesAndEntities(): void
    {
        // Given
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'string-from-stringable';
            }
        };
        $entity = new EntityFixture();
        $entity->uid = 5;
        $linkTarget = new FrontendLinkTarget(1)
            ->withArgument('enum', StringBackedEnum::FirstCase)
            ->withArgument('stringable', $stringable)
            ->withArgument('entity', $entity);

        // When
        $url = (string)$this->buildUri($linkTarget, $GLOBALS['TYPO3_REQUEST']);

        // Then
        self::assertStringStartsWith('/?entity=5&enum=first&stringable=string-from-stringable&cHash=', $url);
    }

    /**
     * A format that the extension service maps to page type 0 renders no page type.
     */
    #[Test]
    public function withFormatMappedToDefaultPageTypeRendersNoPageType(): void
    {
        // Given
        $this->frontendUriGenerator = new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $this->get(LinkFactoryInterface::class));
        $linkTarget = new FrontendLinkTarget(1)->withFormat('txt');

        // When
        $url = (string)$this->buildUri($linkTarget, $GLOBALS['TYPO3_REQUEST'], new FrontendUriGeneratorOptions(), 'SomeOtherExtensionName');

        // Then
        self::assertSame('/', $url);
    }

    #[Test]
    public function withQueryStringsAddedEnabledWithQueryStringMethodGET(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $this->getServerRequest()
            ->withQueryParams(['foo' => 'bar'])
            ->withAttribute('routing', new PageArguments(1, '0', ['foo' => 'bar']));

        self::assertStringStartsWith(
            '/?foo=bar&cHash=',
            (string)$this->buildUri(
                (new FrontendLinkTarget(1)),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withGlobalGetParametersAddedToArguments()
            )
        );
    }

    #[Test]
    public function withQueryStringsAddedEnabledWithArguments(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $this->getServerRequest()
            ->withQueryParams(['a' => '1', 'b' => '2'])
            ->withAttribute('routing', new PageArguments(1, '0', ['a' => '1', 'b' => '2']));

        self::assertStringStartsWith(
            '/?a=1&b=2&c=3&cHash=',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withArgument('c', '3'),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withGlobalGetParametersAddedToArguments()
            )
        );
    }

    #[Test]
    public function withUntrustedQueryStringsAddedEnabledAlsoIncludesUnroutedArguments(): void
    {
        // 'b' is not part of the routed arguments, only of the raw ("untrusted") query arguments.
        $GLOBALS['TYPO3_REQUEST'] = $this->getServerRequest()
            ->withQueryParams(['a' => '1', 'b' => '2'])
            ->withAttribute('routing', new PageArguments(1, '0', ['a' => '1'], [], ['b' => '2']));

        self::assertStringStartsWith(
            '/?a=1&b=2&cHash=',
            (string)$this->buildUri(
                new FrontendLinkTarget(1),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withUntrustedGlobalGetParametersAddedToArguments()
            )
        );
    }

    #[Test]
    public function trustedQueryStringsAddedEnabledDoesNotIncludeUnroutedArguments(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $this->getServerRequest()
            ->withQueryParams(['a' => '1', 'b' => '2'])
            ->withAttribute('routing', new PageArguments(1, '0', ['a' => '1'], [], ['b' => '2']));

        self::assertStringStartsWith(
            '/?a=1&cHash=',
            (string)$this->buildUri(
                new FrontendLinkTarget(1),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withGlobalGetParametersAddedToArguments()
            )
        );
    }

    #[Test]
    public function withQueryStringsAddedEnabledWithArgumentsWithArgumentsToBeExcludedFromQueryString(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $this->getServerRequest()
            ->withQueryParams(['a' => '1', 'b' => '2'])
            ->withAttribute('routing', new PageArguments(1, '0', ['a' => '1', 'b' => '2']));

        self::assertStringStartsWith(
            '/?a=1&c=3&cHash=',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withArgument('c', '3'),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()
                    ->withGlobalGetParametersAddedToArguments()
                    ->withExcludedArgumentsFromGlobalGetParameters(['b'])
            )
        );
    }

    #[Test]
    public function withFragment(): void
    {
        self::assertSame(
            '/#fragment',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withFragment('fragment'),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function withNoCacheQueryArgument(): void
    {
        self::assertSame(
            '/?no_cache=1',
            (string)$this->buildUri(
                (new FrontendLinkTarget(1)),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withNoCacheQueryArgumentEnabled()
            )
        );
    }

    #[Test]
    public function withAbsoluteUriRenderingEnabled(): void
    {
        self::assertSame(
            'http://' . self::HOST . '/',
            (string)$this->buildUri(
                new FrontendLinkTarget(1),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withAbsoluteUriRenderingEnabled()
            )
        );
    }

    #[Test]
    public function withAbsoluteUriRenderingEnabledWithHttpsScheme(): void
    {
        self::assertSame(
            'https://' . self::HOST . '/',
            (string)$this->buildUri(
                new FrontendLinkTarget(1)->withScheme('https'),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withAbsoluteUriRenderingEnabled()
            )
        );
    }

    #[Test]
    public function withLinksToAccessRestrictedPagesDisabled(): void
    {
        self::assertSame(
            '',
            (string)$this->buildUri(
                new FrontendLinkTarget(4),
                $GLOBALS['TYPO3_REQUEST']
            )
        );
    }

    #[Test]
    public function withLinksToAccessRestrictedPagesEnabled(): void
    {
        self::assertSame(
            '/restricted',
            (string)$this->buildUri(
                new FrontendLinkTarget(4),
                $GLOBALS['TYPO3_REQUEST'],
                new FrontendUriGeneratorOptions()->withLinksToAccessRestrictedPagesEnabled()
            )
        );
    }

    private function buildUri(FrontendLinkTarget $linkTarget, ServerRequestInterface $request, ?FrontendUriGeneratorOptions $options = null, ?string $extensionName = null): UriInterface
    {
        $contentObjectRenderer = $this->get(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);

        return $this->frontendUriGenerator->generate(
            $linkTarget,
            $request->withAttribute('currentContentObject', $contentObjectRenderer),
            $options,
            $extensionName
        );
    }

    private function getServerRequest(): ServerRequest
    {
        return $GLOBALS['TYPO3_REQUEST'];
    }
}
