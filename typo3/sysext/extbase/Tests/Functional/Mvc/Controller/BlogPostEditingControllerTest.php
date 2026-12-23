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

namespace TYPO3\CMS\Extbase\Tests\Functional\Mvc\Controller;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Extbase\Mvc\Exception\InvalidControllerNameException;
use TYPO3\CMS\Extbase\Security\HashScope;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Repository\BlogRepository;

final class BlogPostEditingControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8', 'iso' => 'en', 'hrefLang' => 'en-US', 'direction' => ''],
        'DE' => ['id' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF8', 'iso' => 'de', 'hrefLang' => 'de-DE', 'direction' => ''],
    ];
    protected array $testExtensionsToLoad = ['typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example'];
    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'encryptionKey' => '1234123412341234123412341234123412341234123412341234123412341234',
        ],
        'FE' => [
            'debug' => true,
        ],
    ];

    private function setUpFrontendRootPageForTestCase(): void
    {
        $this->setUpFrontendRootPage(
            1,
            [
                'EXT:extbase/Tests/Functional/Fixtures/Extensions/blog_example/Configuration/TypoScript/setup.typoscript',
                'EXT:extbase/Tests/Functional/Fixtures/Extensions/blog_example/Configuration/TypoScript/Frontend/setup.typoscript',
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
            ]
        );
    }

    #[Test]
    public function fullyLocalizedFormSubmissionPersistsDataOfSelectedBlogForRequestedTranslation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $postLink = '/de/home';
        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting' => [
                'action' => 'persist',
                'controller' => 'BlogPostEditing',
            ],
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $postPayload = [
            'tx_blogexample_blogpostediting' => [
                'blog' => [
                    '__identity' => '1',
                    'title' => 'Blog 1 EN UPDATED', // updated
                    'categories' => [
                        0 => 1,
                        1 => 5,
                        // removed: 7
                    ],
                ],
                '__referrer' => [
                    '@extension' => 'BlogExample',
                    '@controller' => 'BlogPostEditing',
                    '@action' => 'edit',
                    'arguments' => 'YTozOntzOjY6ImFjdGlvbiI7czo0OiJlZGl0IjtzOjQ6ImJsb2ciO3M6MToiMSI7czoxMDoiY29udHJvbGxlciI7czoxNToiQmxvZ1Bvc3RFZGl0aW5nIjt9752ab689b2d660a727f9a5171abf7fb78da3c1224514b8d9441956c39197ac68',
                    '@request' => '{"@extension":"BlogExample","@controller":"BlogPostEditing","@action":"edit"}501c75e4c5bdd3c610586f4acd8d2c829038591a2e67b3454d744d8a1fbe02f5',
                ],
                '__trustedProperties' => '{"blog":{"title":1,"categories":[1,1,1,1],"__identity":1},"submit":1}9e8b66dfa5641715e8d0a9e0596300de351ac23da8f8c11fe38700de2c1b0a80',
                //this variant with ":1" instead of ":[1,1,1,1]" does not work
                //'__trustedProperties' => '{"blog":{"title":1,"categories":1,"__identity":1},"submit":1}e446d223c1caf949a45b4eb08744955b00e3741a',
            ],
        ];
        $requestContext = new InternalRequestContext();

        $request = new InternalRequest('https://www.acme.com' . $postLink)
            ->withMethod('POST')
            ->withQueryParams($args)
            ->withParsedBody($postPayload)
            ->withBody($this->createBodyFromArray($postPayload))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');

        $response = $this->executeFrontendSubRequest($request, $requestContext);
        $this->resetLeakedFrontendContextWorkaround();
        self::assertSame(303, $response->getStatusCode());

        // The submission above updates the DE translation (uid 2) of blog 1. Fetch blog 1 with an
        // explicit DE language aspect, so the language overlay resolves to the translated record.
        // Before the workaround reset above, this aspect leaked in implicitly from the frontend
        // sub-request - including its exact fallback chain [0, 'pageNotFound']. Since the Extbase
        // persistence session identifier contains the fallback chain, the DataMapper previously
        // reused the in-memory object graph of the frontend request instead of re-fetching from
        // the database, so the assertions below never verified persisted data at all.
        GeneralUtility::makeInstance(Context::class)->setAspect(
            'language',
            new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_ON_WITH_FLOATING, [0])
        );
        $blogRepository = $this->get(BlogRepository::class);
        $blog = $blogRepository->findByUid(1);
        // The title has been correctly persisted to the translated record (uid 2)
        self::assertSame('Blog 1 EN UPDATED', $blog->getTitle());
        $categoryUids = [];
        foreach ($blog->getCategories() as $category) {
            $categoryUids[] = $category->getUid();
        }
        // @todo The following assertions document current - inconsistent - persistence behavior
        //       (see #90430 and the MM handling epic #108986): scalar properties of a translated
        //       aggregate root are persisted to the localized record (uid 2, see title assertion
        //       above), while the MM relation change (removal of category 7) is written against
        //       the default language record (uid 1). Reading, in turn, resolves MM relations via
        //       the localized uid (2), which still holds all three categories, so the category
        //       removal submitted above is not visible here. Once write and read side agree on
        //       which uid owns the MM rows of a translated record, the object assertion must
        //       become [1, 5] and the database assertion must be adapted to the chosen storage
        //       semantics.
        self::assertSame([1, 5, 7], $categoryUids);
        $categoryUidsInDatabase = $this->getConnectionPool()
            ->getConnectionForTable('sys_category_record_mm')
            ->select(
                ['uid_local'],
                'sys_category_record_mm',
                ['uid_foreign' => 1, 'tablenames' => 'tx_blogexample_domain_model_blog', 'fieldname' => 'categories'],
                [],
                ['uid_local' => 'ASC']
            )
            ->fetchFirstColumn();
        self::assertEquals([1, 5], $categoryUidsInDatabase);
    }

    /**
     * @todo move this helper method to TF?
     */
    private function createBodyFromArray(array $postPayload): StreamInterface
    {
        $streamFactory = $this->get(StreamFactoryInterface::class);
        return $streamFactory->createStream(HttpUtility::buildQueryString($postPayload));
    }

    #[Test]
    public function fullyLocalizedListDisplaysBlogsForRequestedDefaultLanguage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );

        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com/home');
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        $content = (string)$response->getBody();
        self::assertStringContainsString('<div id="c1"', $content);
        self::assertStringContainsString('Intro for EN', $content);
        self::assertStringContainsString('<li><span class="blogtitle">Blog2</span>', $content);
        self::assertStringContainsString('<li><span class="blogtitle">Blog1 EN</span>', $content);
        self::assertStringContainsString('<li>Category 1 (English)</li>', $content);
        self::assertStringContainsString('<li>Category 4 (English)</li>', $content);
        self::assertStringContainsString('<li>Category 5 (English)</li>', $content);
    }

    #[Test]
    public function fullyLocalizedListDisplaysBlogsForRequestedGermanLanguage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com/de/home');
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        $content = (string)$response->getBody();
        self::assertStringContainsString('<a id="c2"></a>', $content);
        self::assertStringContainsString('Intro for DE', $content);
        self::assertStringContainsString('<li><span class="blogtitle">Blog3</span>', $content);
        self::assertStringContainsString('<li><span class="blogtitle">Blog1 DE</span>', $content);
        self::assertStringContainsString("<li>Category 1 (German)</li>\n", $content);
        self::assertStringContainsString("<li>Category 4 (German)</li>\n", $content);
    }

    #[Test]
    public function fullyLocalizedDetailDisplaysSelectedBlogForRequestedDefaultLanguage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );

        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting[action]' => 'view',
            'tx_blogexample_blogpostediting[blog]' => 3,
            'tx_blogexample_blogpostediting[controller]' => 'BlogPostEditing',
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $detailLink = '/home?' . HttpUtility::buildQueryString($args);
        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com' . $detailLink);
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        // Evaluate single view
        $content = (string)$response->getBody();
        self::assertStringContainsString('<h2>Blog2</h2>', $content);
        self::assertStringContainsString('<p>#3</p>', $content);
    }

    #[Test]
    public function fullyLocalizedDetailDisplaysSelectedBlogForRequestedTranslation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting[action]' => 'view',
            'tx_blogexample_blogpostediting[blog]' => 4,
            'tx_blogexample_blogpostediting[controller]' => 'BlogPostEditing',
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $detailLink = '/de/home?' . HttpUtility::buildQueryString($args);
        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com' . $detailLink);
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        // Evaluate single view
        $content = (string)$response->getBody();
        self::assertStringContainsString('<h2>Blog3</h2>', $content);
        self::assertStringContainsString('<p>#4</p>', $content);
    }

    #[Test]
    public function fullyLocalizedFormEditDisplaysSelectedBlogForRequestedDefaultLanguage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );

        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting[action]' => 'edit',
            'tx_blogexample_blogpostediting[blog]' => 1,
            'tx_blogexample_blogpostediting[controller]' => 'BlogPostEditing',
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $detailLink = '/home?' . HttpUtility::buildQueryString($args);
        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com' . $detailLink);
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        // Evaluate edit view
        $content = (string)$response->getBody();

        // Ensure basic extbase f:form handling
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[blog][__identity]" value="1"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@extension]" value="BlogExample"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@controller]" value="BlogPostEditing"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@action]" value="edit"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][arguments]" value="YTozOntzOjY6ImFjdGlvbiI7czo0OiJlZGl0IjtzOjQ6ImJsb2ciO3M6MToiMSI7czoxMDoiY29udHJvbGxlciI7czoxNToiQmxvZ1Bvc3RFZGl0aW5nIjt9752ab689b2d660a727f9a5171abf7fb78da3c1224514b8d9441956c39197ac68"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@request]" value="{&quot;@extension&quot;:&quot;BlogExample&quot;,&quot;@controller&quot;:&quot;BlogPostEditing&quot;,&quot;@action&quot;:&quot;edit&quot;}501c75e4c5bdd3c610586f4acd8d2c829038591a2e67b3454d744d8a1fbe02f5"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__trustedProperties]" value="{&quot;blog&quot;:{&quot;title&quot;:1,&quot;categories&quot;:[1,1,1,1],&quot;__identity&quot;:1},&quot;submit&quot;:1}9e8b66dfa5641715e8d0a9e0596300de351ac23da8f8c11fe38700de2c1b0a80"', $content);

        // Ensure f:form.textfield
        self::assertStringContainsString('<input id="persist-title" type="text" name="tx_blogexample_blogpostediting[blog][title]" value="Blog1 EN" required="required" />', $content);

        // Ensure assigned categories
        self::assertMatchesRegularExpression('@<ul class="available-categories-list">\s*'
            . '<li>#1 - Category 1 \(English\)</li>\s*'
            . '<li>#3 - Category 2 \(Only english\)</li>\s*'
            . '<li>#5 - Category 4 \(English\)</li>\s*'
            . '<li>#7 - Category 5 \(English\)</li>\s*'
            . '</ul>@', $content);
        self::assertMatchesRegularExpression('@<ul class="set-categories-list">\s*'
            . '<li>#1 - Category 1 \(English\)</li>\s*'
            . '<li>#5 - Category 4 \(English\)</li>\s*'
            . '<li>#7 - Category 5 \(English\)</li>\s*'
            . '</ul>@', $content);

        // Ensure f:form.select
        self::assertMatchesRegularExpression('@<input type="hidden" name="tx_blogexample_blogpostediting\[blog\]\[categories\]" value="" /><select id="persist-categories" multiple="multiple" name="tx_blogexample_blogpostediting\[blog\]\[categories\]\[\]">'
            . '<option value="1" selected="selected">Category 1 \(English\)</option>\s*'
            . '<option value="3">Category 2 \(Only english\)</option>\s*'
            . '<option value="5" selected="selected">Category 4 \(English\)</option>\s*'
            . '<option value="7" selected="selected">Category 5 \(English\)</option>\s*'
            . '</select>@', $content);
    }

    #[Test]
    public function fullyLocalizedFormEditDisplaysSelectedBlogForRequestedTranslation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting[action]' => 'edit',
            'tx_blogexample_blogpostediting[blog]' => 1,
            'tx_blogexample_blogpostediting[controller]' => 'BlogPostEditing',
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $detailLink = '/de/home?' . HttpUtility::buildQueryString($args);
        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com' . $detailLink);
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        // Evaluate edit view
        $content = (string)$response->getBody();

        // Ensure basic extbase f:form handling
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[blog][__identity]" value="1"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@extension]" value="BlogExample"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@controller]" value="BlogPostEditing"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@action]" value="edit"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][arguments]" value="YTozOntzOjY6ImFjdGlvbiI7czo0OiJlZGl0IjtzOjQ6ImJsb2ciO3M6MToiMSI7czoxMDoiY29udHJvbGxlciI7czoxNToiQmxvZ1Bvc3RFZGl0aW5nIjt9752ab689b2d660a727f9a5171abf7fb78da3c1224514b8d9441956c39197ac68"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__referrer][@request]" value="{&quot;@extension&quot;:&quot;BlogExample&quot;,&quot;@controller&quot;:&quot;BlogPostEditing&quot;,&quot;@action&quot;:&quot;edit&quot;}501c75e4c5bdd3c610586f4acd8d2c829038591a2e67b3454d744d8a1fbe02f5"', $content);
        self::assertStringContainsString('<input type="hidden" name="tx_blogexample_blogpostediting[__trustedProperties]" value="{&quot;blog&quot;:{&quot;title&quot;:1,&quot;categories&quot;:[1,1,1,1],&quot;__identity&quot;:1},&quot;submit&quot;:1}9e8b66dfa5641715e8d0a9e0596300de351ac23da8f8c11fe38700de2c1b0a80"', $content);

        // Ensure f:form.textfield
        self::assertStringContainsString('<input id="persist-title" type="text" name="tx_blogexample_blogpostediting[blog][title]" value="Blog1 DE" required="required" />', $content);

        // Ensure assigned categories
        self::assertMatchesRegularExpression('@<ul class="available-categories-list">\s*'
            . '<li>#1 - Category 1 \(German\)</li>\s*'
            . '<li>#4 - Category 3 \(Only german\)</li>\s*'
            . '<li>#5 - Category 4 \(German\)</li>\s*'
            . '<li>#7 - Category 5 \(German\)</li>\s*'
            . '</ul>@', $content);
        self::assertMatchesRegularExpression('@<ul class="set-categories-list">\s*'
            . '<li>#1 - Category 1 \(German\)</li>\s*'
            . '<li>#5 - Category 4 \(German\)</li>\s*'
            . '<li>#7 - Category 5 \(German\)</li>\s*'
            . '</ul>@', $content);

        self::assertMatchesRegularExpression('@<input type="hidden" name="tx_blogexample_blogpostediting\[blog\]\[categories\]" value="" /><select id="persist-categories" multiple="multiple" name="tx_blogexample_blogpostediting\[blog\]\[categories\]\[\]">'
            . '<option value="1" selected="selected">Category 1 \(German\)</option>\s*'
            . '<option value="4">Category 3 \(Only german\)</option>\s*'
            . '<option value="5" selected="selected">Category 4 \(German\)</option>\s*'
            . '<option value="7" selected="selected">Category 5 \(German\)</option>\s*'
            . '</select>@', $content);
    }

    #[Test]
    public function createANewBlogRecordThroughExtbaseShowsProperEditingForm(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting[action]' => 'new',
            'tx_blogexample_blogpostediting[controller]' => 'BlogPostEditing',
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $detailLink = '/de/home?' . HttpUtility::buildQueryString($args);
        $requestContext = new InternalRequestContext();
        $request = new InternalRequest('https://www.acme.com' . $detailLink);
        $response = $this->executeFrontendSubRequest($request, $requestContext);
        self::assertSame(200, $response->getStatusCode());

        // Evaluate edit view
        $content = (string)$response->getBody();

        self::assertStringContainsString('<input id="persist-title" type="text" name="tx_blogexample_blogpostediting[blog][title]" value="" required="required" />', $content);

        // Also currently contains "wrong" identity assumptions:
        self::assertMatchesRegularExpression('@<input type="hidden" name="tx_blogexample_blogpostediting\[blog\]\[categories\]" value="" /><select id="persist-categories" multiple="multiple" name="tx_blogexample_blogpostediting\[blog\]\[categories\]\[\]">'
            . '<option value="1_2">TYPO3Tests\\\BlogExample\\\Domain\\\Model\\\Category:1</option>\s*'
            . '<option value="4">TYPO3Tests\\\BlogExample\\\Domain\\\Model\\\Category:4</option>\s*'
            . '<option value="5_6">TYPO3Tests\\\BlogExample\\\Domain\\\Model\\\Category:5</option>\s*'
            . '<option value="7_8">TYPO3Tests\\\BlogExample\\\Domain\\\Model\\\Category:7</option>\s*'
            . '</select>@', $content);
    }

    #[Test]
    public function addingANewBlogRecordThroughExtbaseCreatesRecord(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $postLink = '/de/home';
        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting' => [
                'action' => 'create',
                'controller' => 'BlogPostEditing',
            ],
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $postPayload = [
            'tx_blogexample_blogpostediting' => [
                'blog' => [
                    'title' => 'A new blog entry',
                    'categories' => [
                        0 => 7,
                    ],
                ],
                '__referrer' => [
                    '@extension' => 'BlogExample',
                    '@controller' => 'BlogPostEditing',
                    '@action' => 'new',
                    'arguments' => 'YToyOntzOjY6ImFjdGlvbiI7czozOiJuZXciO3M6MTA6ImNvbnRyb2xsZXIiO3M6MTU6IkJsb2dQb3N0RWRpdGluZyI7fQ==' . $this->calculateHmac('YToyOntzOjY6ImFjdGlvbiI7czozOiJuZXciO3M6MTA6ImNvbnRyb2xsZXIiO3M6MTU6IkJsb2dQb3N0RWRpdGluZyI7fQ==', HashScope::ReferringArguments),
                    '@request' => '{"@extension":"BlogExample","@controller":"BlogPostEditing","@action":"new"}' . $this->calculateHmac('{"@extension":"BlogExample","@controller":"BlogPostEditing","@action":"new"}', HashScope::ReferringRequest),
                ],
                '__trustedProperties' => '{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}' . $this->calculateHmac('{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}', HashScope::TrustedProperties),
            ],
        ];
        $requestContext = new InternalRequestContext();

        $request = new InternalRequest('https://www.acme.com' . $postLink)
            ->withMethod('POST')
            ->withQueryParams($args)
            ->withParsedBody($postPayload)
            ->withBody($this->createBodyFromArray($postPayload))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');

        $response = $this->executeFrontendSubRequest($request, $requestContext);
        $this->resetLeakedFrontendContextWorkaround();
        self::assertSame(303, $response->getStatusCode());

        $blogRepository = $this->get(BlogRepository::class);
        $blog = $blogRepository->findByUid(5);
        self::assertSame('A new blog entry', $blog->getTitle());
        $categoryUids = [];
        foreach ($blog->getCategories() as $category) {
            $categoryUids[] = $category->getUid();
        }
        self::assertSame([7], $categoryUids);
    }

    #[Test]
    public function addingANewBlogRecordWithValidationFailuresIsPrevented(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );

        $postLink = '/de/home';
        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting' => [
                'action' => 'create',
                'controller' => 'BlogPostEditing',
            ],
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $postPayload = [
            'tx_blogexample_blogpostediting' => [
                'blog' => [
                    'title' => '', // This intentionally left blank!
                    'categories' => [
                        0 => 7,
                    ],
                ],
                '__referrer' => [
                    '@extension' => 'BlogExample',
                    '@controller' => 'BlogPostEditing',
                    '@action' => 'new',
                    'arguments' => 'YToyOntzOjY6ImFjdGlvbiI7czozOiJuZXciO3M6MTA6ImNvbnRyb2xsZXIiO3M6MTU6IkJsb2dQb3N0RWRpdGluZyI7fQ==' . $this->calculateHmac('YToyOntzOjY6ImFjdGlvbiI7czozOiJuZXciO3M6MTA6ImNvbnRyb2xsZXIiO3M6MTU6IkJsb2dQb3N0RWRpdGluZyI7fQ==', HashScope::ReferringArguments),
                    '@request' => '{"@extension":"BlogExample","@controller":"BlogPostEditing","@action":"new"}' . $this->calculateHmac('{"@extension":"BlogExample","@controller":"BlogPostEditing","@action":"new"}', HashScope::ReferringRequest),
                ],
                '__trustedProperties' => '{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}' . $this->calculateHmac('{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}', HashScope::TrustedProperties),
            ],
        ];
        $requestContext = new InternalRequestContext();

        $request = new InternalRequest('https://www.acme.com' . $postLink)
            ->withMethod('POST')
            ->withQueryParams($args)
            ->withParsedBody($postPayload)
            ->withBody($this->createBodyFromArray($postPayload))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');

        $response = $this->executeFrontendSubRequest($request, $requestContext);
        $this->resetLeakedFrontendContextWorkaround();
        self::assertSame(200, $response->getStatusCode());

        // Evaluate new view, expect validation failures
        $content = (string)$response->getBody();

        self::assertStringContainsString('[ERROR] The submitted data is invalid. Please check your input and try again.', $content);
        self::assertStringContainsString('blog.title: The given subject was empty', $content);
        self::assertStringNotContainsString('BlogPostEditingController', $content);
        self::assertStringNotContainsString('createAction', $content);

        $blogRepository = $this->get(BlogRepository::class);
        $blog = $blogRepository->findByUid(5);
        self::assertNull($blog);
    }

    /**
     * The referring form belongs to a plugin of another extension, so Extbase forwards
     * back to a controller the current plugin does not know.
     */
    #[Test]
    public function validationFailureOfFormRenderedByOtherPluginThrowsInvalidControllerNameException(): void
    {
        // Given: a form of another extension's plugin which posts to plugin "BlogPostEditing"
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN'], 'strict'),
            ]
        );
        $args = [
            'id' => 3,
            'tx_blogexample_blogpostediting' => [
                'action' => 'create',
                'controller' => 'BlogPostEditing',
            ],
        ];
        $args = $this->enrichArgumentsWithChash($args);
        $referrer = '{"@extension":"OtherExtension","@controller":"OtherForm","@action":"index"}';
        $trustedProperties = '{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}';
        $postPayload = [
            'tx_blogexample_blogpostediting' => [
                'blog' => [
                    'title' => '', // This intentionally left blank!
                    'categories' => [
                        0 => 7,
                    ],
                ],
                '__referrer' => [
                    '@request' => $referrer . $this->calculateHmac($referrer, HashScope::ReferringRequest),
                ],
                '__trustedProperties' => $trustedProperties . $this->calculateHmac($trustedProperties, HashScope::TrustedProperties),
            ],
        ];
        $request = new InternalRequest('https://www.acme.com/de/home')
            ->withMethod('POST')
            ->withQueryParams($args)
            ->withParsedBody($postPayload)
            ->withBody($this->createBodyFromArray($postPayload))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');

        // Then: the unknown controller is reported
        $this->expectException(InvalidControllerNameException::class);
        $this->expectExceptionCode(1798016818);
        $this->expectExceptionMessage('Cannot forward to controller "OtherForm": it is not configured for plugin "BlogExample_BlogPostEditing". Add it to ExtensionUtility::configurePlugin() to forward to it.');

        // When: validation fails and Extbase forwards back to the referring form
        $this->executeFrontendSubRequest($request, new InternalRequestContext());
    }

    /**
     * A request with failing argument validation and without a referrer (bot, hand-crafted
     * request) is answered by errorAction() with a plain HTML response and status 400. That
     * body is shown to visitors as well and must not reveal the controller class or the action
     * method name (#106462).
     */
    #[Test]
    public function failedValidationWithoutReferrerRespondsWithStatus400WithoutExposingControllerInternals(): void
    {
        // Given: a blog form submission with an empty title and no referrer at all
        $this->importCSVDataSet(__DIR__ . '/Fixture/BlogPostEditingData.csv');
        $this->setUpFrontendRootPageForTestCase();
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://www.acme.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        $query = $this->enrichArgumentsWithChash([
            'id' => 3,
            'tx_blogexample_blogpostediting' => ['action' => 'create', 'controller' => 'BlogPostEditing'],
        ]);
        $trustedProperties = '{"blog":{"title":1,"categories":[1,1,1,1]},"submit":1}';
        $payload = [
            'tx_blogexample_blogpostediting' => [
                'blog' => ['title' => '', 'categories' => [0 => 7]],
                '__trustedProperties' => $trustedProperties . $this->calculateHmac($trustedProperties, HashScope::TrustedProperties),
            ],
        ];
        $request = new InternalRequest('https://www.acme.com/home')
            ->withMethod('POST')
            ->withQueryParams($query)
            ->withParsedBody($payload)
            ->withBody($this->createBodyFromArray($payload))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');

        // When: the frontend request is executed
        $response = $this->executeFrontendSubRequest($request, new InternalRequestContext());
        $this->resetLeakedFrontendContextWorkaround();

        // Then: status 400, and the body does not reveal the controller class or action method
        self::assertSame(400, $response->getStatusCode());
        $content = (string)$response->getBody();
        self::assertStringContainsString('The submitted data is invalid. Please check your input and try again.', $content);
        self::assertStringNotContainsString('BlogPostEditingController', $content);
        self::assertStringNotContainsString('createAction', $content);
    }

    /**
     * @todo Remove this workaround once typo3/testing-framework properly restores global state
     *       after executeFrontendSubRequest(): Bootstrap::init() - called for every frontend
     *       sub-request - builds a fresh DI container and registers it globally via
     *       GeneralUtility::setContainer(), but FrameworkState::pop() never restores the previous
     *       container afterwards. As a consequence, everything resolved through
     *       GeneralUtility::makeInstance() in test scope after the sub-request - such as Extbase
     *       Typo3QuerySettings and with it the language aspect used by Repository::findByUid() -
     *       operates on the Context of the *frontend request* (here: language DE with
     *       fallbackType=strict) instead of the pristine default Context of the test scope. With
     *       a strict language aspect, untranslated records would be hidden by the language
     *       overlay and findByUid() would return null. Resetting the language aspect ensures the
     *       persistence assertions run in default language context.
     */
    private function resetLeakedFrontendContextWorkaround(): void
    {
        GeneralUtility::makeInstance(Context::class)->setAspect('language', new LanguageAspect());
    }

    private function enrichArgumentsWithChash($arguments): array
    {
        $arguments['cHash'] = $this->get(CacheHashCalculator::class)
            ->generateForParameters(HttpUtility::buildQueryString($arguments));
        return $arguments;
    }

    private function calculateHmac(string $value, HashScope $hashScope): string
    {
        $secret = $this->configurationToUseInTestInstance['SYS']['encryptionKey'] . $hashScope->prefix();
        return hash_hmac(HashAlgo::SHA3_256->value, $value, $secret);
    }
}
