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

namespace TYPO3\CMS\Core\Tests\Functional\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\TranslationDomainMapper;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FluidEmailTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_fluid_email',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'l10n' => [
                        'backend' => TransientMemoryBackend::class,
                    ],
                ],
            ],
        ],
    ];

    public static function systemEmailFooterNamesTheSenderDataProvider(): \Generator
    {
        $requestWithHost = new ServerRequest('https://example.com/typo3/')->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)->withAttribute(
            'normalizedParams',
            new NormalizedParams(
                ['HTTP_HOST' => 'example.com', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php'],
                [],
                '/var/www/html/index.php',
                '/var/www/html'
            )
        );
        $requestWithoutHost = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)->withAttribute(
            'normalizedParams',
            new NormalizedParams(['SCRIPT_NAME' => 'vendor/bin/typo3'], [], '/var/www/html/vendor/bin/typo3', '/var/www/html')
        );
        foreach ([FluidEmail::FORMAT_PLAIN, FluidEmail::FORMAT_HTML] as $format) {
            yield $format . ': site name and URL' => [
                $format,
                'ACME Inc',
                $requestWithHost,
                'This email was sent by ACME Inc from https://example.com/. Please contact',
            ];
            yield $format . ': site name without request' => [
                $format,
                'ACME Inc',
                null,
                'This email was sent by ACME Inc. Please contact',
            ];
            yield $format . ': site name with request without host' => [
                $format,
                'ACME Inc',
                $requestWithoutHost,
                'This email was sent by ACME Inc. Please contact',
            ];
            yield $format . ': URL without site name' => [
                $format,
                '',
                $requestWithHost,
                'This email was sent from https://example.com/. Please contact',
            ];
            yield $format . ': neither site name nor URL' => [
                $format,
                '',
                null,
                'Please contact',
            ];
        }
    }

    #[DataProvider('systemEmailFooterNamesTheSenderDataProvider')]
    #[Test]
    public function systemEmailFooterNamesTheSender(string $format, string $siteName, ?ServerRequest $request, string $expectedFooter): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['sitename'] = $siteName;
        $subject = new FluidEmail();
        if ($request !== null) {
            $subject->setRequest($request);
        }
        $subject
            ->format($format)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Content')
            ->to('some-recipient@example.com');

        $body = $format === FluidEmail::FORMAT_HTML ? strip_tags((string)$subject->getHtmlBody(true)) : (string)$subject->getTextBody(true);
        $footer = trim((string)preg_replace('/\s+/', ' ', substr($body, (int)strrpos($body, 'Content') + strlen('Content'))));

        self::assertStringStartsWith($expectedFooter . ' your site administrator', $footer);
    }

    public static function systemEmailFooterOmitsLoginCopyrightNoticeDataProvider(): \Generator
    {
        yield FluidEmail::FORMAT_PLAIN => [FluidEmail::FORMAT_PLAIN];
        yield FluidEmail::FORMAT_HTML => [FluidEmail::FORMAT_HTML];
    }

    #[DataProvider('systemEmailFooterOmitsLoginCopyrightNoticeDataProvider')]
    #[Test]
    public function systemEmailFooterOmitsLoginCopyrightNotice(string $format): void
    {
        $subject = new FluidEmail();
        $subject
            ->format($format)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Content')
            ->to('some-recipient@example.com');

        $body = $format === FluidEmail::FORMAT_HTML ? strip_tags((string)$subject->getHtmlBody(true)) : (string)$subject->getTextBody(true);
        $body = (string)preg_replace('/\s+/', ' ', $body);

        self::assertStringNotContainsString('Obstructing the appearance of this notice', $body);
        self::assertStringNotContainsString('absolutely no warranty', $body);
        self::assertStringContainsString('Powered by TYPO3 - inspiring people to share!', $body);
    }

    public static function systemEmailRendersFooterWithOutdatedLabelDomainCacheDataProvider(): \Generator
    {
        yield FluidEmail::FORMAT_PLAIN => [FluidEmail::FORMAT_PLAIN];
        yield FluidEmail::FORMAT_HTML => [FluidEmail::FORMAT_HTML];
    }

    #[DataProvider('systemEmailRendersFooterWithOutdatedLabelDomainCacheDataProvider')]
    #[Test]
    public function systemEmailRendersFooterWithOutdatedLabelDomainCache(string $format): void
    {
        $translationDomainMapper = $this->get(TranslationDomainMapper::class);
        $domains = $translationDomainMapper->findLabelResourcesInPackage('core');
        unset($domains['core.mail']);
        $this->get(CacheManager::class)->getCache('l10n')->set(
            'translation-domains-of-package-core-' . str_replace('.', '-', new Typo3Version()->getVersion()),
            $domains
        );
        self::assertArrayNotHasKey('core.mail', $translationDomainMapper->findLabelResourcesInPackage('core'));

        $subject = new FluidEmail();
        $subject
            ->format($format)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Content')
            ->to('some-recipient@example.com');

        $body = $format === FluidEmail::FORMAT_HTML ? (string)$subject->getHtmlBody(true) : (string)$subject->getTextBody(true);

        self::assertStringContainsString('Powered by TYPO3 - inspiring people to share!', $body);
    }

    public static function systemEmailUsesMailLogoBeforeLoginLogoDataProvider(): \Generator
    {
        yield 'url' => ['https://example.com/mail-logo.png', 'https://example.com/mail-logo.png'];
        yield 'EXT' => ['EXT:core/Resources/Public/Images/typo3_black.svg', 'typo3_black.svg'];
        yield 'PKG' => ['PKG:typo3/cms-core:Resources/Public/Images/typo3_black.svg', 'typo3_black.svg'];
    }

    #[DataProvider('systemEmailUsesMailLogoBeforeLoginLogoDataProvider')]
    #[Test]
    public function systemEmailUsesMailLogoBeforeLoginLogo(string $logo, string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['logo'] = $logo;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['backend']['loginLogo'] = 'https://example.com/login-logo.svg';
        $subject = new FluidEmail();
        $subject
            ->format(FluidEmail::FORMAT_HTML)
            ->setTemplate('Default')
            ->from('sender@example.com')
            ->assign('content', 'Content')
            ->to('some-recipient@example.com');

        $body = (string)$subject->getHtmlBody(true);

        self::assertStringContainsString($expected, $body);
        self::assertStringNotContainsString('login-logo.svg', $body);
        self::assertStringContainsString('alt="Logo" width="150"', $body);
    }

    #[Test]
    public function systemEmailFallsBackToLoginLogoIfMailLogoCanNotBeResolved(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['logo'] = 'fileadmin/does-not-exist.png';
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['backend']['loginLogo'] = 'https://example.com/login-logo.svg';
        $subject = new FluidEmail();
        $subject
            ->format(FluidEmail::FORMAT_HTML)
            ->setTemplate('Default')
            ->from('sender@example.com')
            ->assign('content', 'Content')
            ->to('some-recipient@example.com');

        $body = (string)$subject->getHtmlBody(true);

        self::assertStringContainsString('https://example.com/login-logo.svg', $body);
    }

    #[Test]
    public function settingFormatWithTextOnlyGeneratesTextEmail(): void
    {
        $subject = new FluidEmail();
        $subject
            ->format(FluidEmail::FORMAT_PLAIN)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');
        $result = $subject->getBody();
        self::assertEquals('plain', $result->getMediaSubtype());
        self::assertStringContainsString('Plain content from Functional test', $result->bodyToString());
        self::assertEmpty($subject->getHtmlBody());
        self::assertNotEmpty($subject->getTextBody());
    }

    #[Test]
    public function settingFormatWithHtmlOnlyGeneratesHtmlEmail(): void
    {
        $subject = new FluidEmail();
        $subject
            ->format(FluidEmail::FORMAT_HTML)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'HTML content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');
        $result = $subject->getBody();
        self::assertEquals('html', $result->getMediaSubtype());
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result->bodyToString());
        self::assertNotEmpty($subject->getHtmlBody());
        self::assertEmpty($subject->getTextBody());
    }

    #[Test]
    public function customVariableAfterOpeningBodyTagIsRendered(): void
    {
        $layoutSource = file_get_contents(__DIR__ . '/../../../Resources/Private/Layouts/SystemEmail.fluid.html');
        self::assertIsString($layoutSource);
        $templateSource = str_replace(
            ['<body>', '        p {', '</html>'],
            ["<body>\n{customVariable}", "        /* {cssVariable} */\n        p {", "</html>\n<f:section name=\"Main\">Content</f:section>"],
            $layoutSource,
            $replacementCount,
        );
        self::assertSame(3, $replacementCount);

        $subject = new FluidEmail();
        $subject->getView()->getRenderingContext()->getTemplatePaths()->setTemplateSource($templateSource);
        $subject
            ->format(FluidEmail::FORMAT_HTML)
            ->from('benniYYYY@typo3.org')
            ->assign('customVariable', 'rendered-value')
            ->assign('cssVariable', 'unexpected-css-value')
            ->to('some-recipient@example.com');

        $renderedBody = $subject->getBody()->bodyToString();
        self::assertStringContainsString('rendered-value', $renderedBody);
        self::assertStringContainsString('{cssVariable}', $renderedBody);
        self::assertStringNotContainsString('<![CDATA[', $renderedBody);
    }

    #[Test]
    public function settingFormatWithTextAndHtmlGeneratesTwoBodies(): void
    {
        $subject = new FluidEmail();
        $subject
            ->format(FluidEmail::FORMAT_BOTH)
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');
        $result = $subject->getBody();
        self::assertEquals('alternative', $result->getMediaSubtype());
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result->bodyToString());
        self::assertNotEmpty($subject->getHtmlBody());
        self::assertNotEmpty($subject->getTextBody());
    }

    #[Test]
    public function settingNoFormatGeneratesTwoBodies(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('Default')
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');
        $result = $subject->getBody();
        self::assertEquals('alternative', $result->getMediaSubtype());
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result->bodyToString());
        self::assertNotEmpty($subject->getHtmlBody());
        self::assertNotEmpty($subject->getTextBody());
    }

    #[Test]
    public function forcingHtmlBodyGenerationWorks(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_HTML)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');

        // Generate html body with the force argument
        $result = $subject->getHtmlBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert text content was not created
        self::assertNull($subject->getTextBody());

        // Check that subject section is evaluated
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // Check content
        self::assertStringContainsString('<!doctype html>', $result);
        self::assertStringContainsString("<html\n", $result);
        self::assertStringContainsString('</html>', $result);
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result);
    }

    #[Test]
    public function forcingTextBodyGenerationWorks(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_PLAIN)
            ->from('benniYYYY@typo3.org')
            ->subject('Will be overridden in the template')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        // Generate text body with the force argument
        $result = $subject->getTextBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert html content was not created
        self::assertNull($subject->getHtmlBody());

        // Check that subject section is evaluated and overrides the previously defined
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // Check content
        self::assertStringNotContainsString('<!doctype html>', $result);
        self::assertStringNotContainsString("<html\n", $result);
        self::assertStringNotContainsString('</html>', $result);
        self::assertStringContainsString('Plain content from Functional test', $result);
    }

    #[Test]
    public function viewAssignValuesResetsGeneratedHtmlBody(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_HTML)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');

        // Generate html body with the force argument
        $result = $subject->getHtmlBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert text content was not created
        self::assertNull($subject->getTextBody());

        // Check that subject section is evaluated
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // assign new content
        $subject->assign('content', 'Reassigned Plain content <strong>from</strong> Functional test');
        $result2 = $subject->getHtmlBody();

        // Check content
        self::assertStringContainsString('<!doctype html>', $result2);
        self::assertStringContainsString("<html\n", $result2);
        self::assertStringContainsString('</html>', $result2);
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result2);
        self::assertStringContainsString('Reassigned Plain content ', $result2);
    }

    #[Test]
    public function viewAssignValuesResetsGeneratedTextBody(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_PLAIN)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        // Generate text body with the force argument
        $result = $subject->getTextBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert html content was not created
        self::assertNull($subject->getHtmlBody());

        // Check that subject section is evaluated
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // assign new content
        $subject->assign('content', 'Reassigned Plain content from Functional test');
        $result2 = $subject->getTextBody();

        // Assert html content was not created
        self::assertNull($subject->getHtmlBody());

        // Check content
        self::assertStringNotContainsString('<!doctype html>', $result2);
        self::assertStringNotContainsString("<html\n", $result2);
        self::assertStringNotContainsString('</html>', $result2);
        self::assertStringContainsString('Reassigned Plain content ', $result2);
    }

    #[Test]
    public function viewAssignMultiValuesResetsGeneratedHtmlBody(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_HTML)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content <strong>from</strong> Functional test')
            ->to('some-recipient@example.com');

        // Generate html body with the force argument
        $result = $subject->getHtmlBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert text content was not created
        self::assertNull($subject->getTextBody());

        // Check that subject section is evaluated
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // assign new content
        $subject->assignMultiple(['content' => 'Reassigned Plain content <strong>from</strong> Functional test']);
        $result2 = $subject->getHtmlBody();

        // Assert text content was not created
        self::assertNull($subject->getTextBody());

        // Check content
        self::assertStringContainsString('<!doctype html>', $result2);
        self::assertStringContainsString("<html\n", $result2);
        self::assertStringContainsString('</html>', $result2);
        self::assertStringContainsString('&lt;strong&gt;from&lt;/strong&gt;', $result2);
        self::assertStringContainsString('Reassigned Plain content ', $result2);
    }

    #[Test]
    public function viewAssignMultiValuesResetsGeneratedTextBody(): void
    {
        $subject = new FluidEmail();
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_PLAIN)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        // Generate html body with the force argument
        $result = $subject->getTextBody(true);

        // Pre-check, result is not NULL
        self::assertNotNull($result);

        // Assert text content was not created
        self::assertNull($subject->getHtmlBody());

        // Check that subject section is evaluated
        self::assertEquals('FluidEmail subject', $subject->getSubject());

        // assign new content
        $subject->assignMultiple(['content' => 'Reassigned Plain content from Functional test']);
        $result2 = $subject->getTextBody();

        // Check content
        self::assertStringNotContainsString('<!doctype html>', $result2);
        self::assertStringNotContainsString("<html\n", $result2);
        self::assertStringNotContainsString('</html>', $result2);
        self::assertStringContainsString('Reassigned Plain content ', $result2);
    }

    #[Test]
    public function bodiesAreNotRecreatedOnMultipleEnsureValidityCalls(): void
    {
        $subject = new class extends FluidEmail {
            public int $countRenderContentCalled = 0;

            protected function renderContent(string $format): string
            {
                $this->countRenderContentCalled++;
                return parent::renderContent($format);
            }
        };
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_BOTH)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);
    }

    #[Test]
    public function bodiesAreRecreatedOnMultipleEnsureValidityCallsWithAssignUsedInBetween(): void
    {
        $subject = new class extends FluidEmail {
            public int $countRenderContentCalled = 0;

            protected function renderContent(string $format): string
            {
                $this->countRenderContentCalled++;
                return parent::renderContent($format);
            }
        };
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_BOTH)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);

        $subject->assign('content', 'Reassigned plain content from Functional test');

        $subject->ensureValidity();
        $resultPlain = $subject->getTextBody();
        $resultHtml = $subject->getHtmlBody();

        self::assertEquals(4, $subject->countRenderContentCalled);
        self::assertNotNull($resultPlain);
        self::assertNotNull($resultHtml);
        self::assertStringContainsString('Reassigned plain content from Functional test', $resultPlain);
        self::assertStringContainsString('<!doctype html>', $resultHtml);
        self::assertStringContainsString("<html\n", $resultHtml);
        self::assertStringContainsString('</html>', $resultHtml);
        self::assertStringContainsString('Reassigned plain content from Functional test', $resultHtml);
    }

    #[Test]
    public function bodiesAreRecreatedOnMultipleEnsureValidityCallsWithAssignMultipleUsedInBetween(): void
    {
        $subject = new class extends FluidEmail {
            public int $countRenderContentCalled = 0;

            protected function renderContent(string $format): string
            {
                $this->countRenderContentCalled++;
                return parent::renderContent($format);
            }
        };
        $subject
            ->setTemplate('WithSubject')
            ->format(FluidEmail::FORMAT_BOTH)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->to('some-recipient@example.com');

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);

        $subject->assignMultiple(['content' => 'Reassigned plain content from Functional test']);

        $subject->ensureValidity();
        $resultPlain = $subject->getTextBody();
        $resultHtml = $subject->getHtmlBody();

        self::assertEquals(4, $subject->countRenderContentCalled);
        self::assertNotNull($resultPlain);
        self::assertNotNull($resultHtml);
        self::assertStringContainsString('Reassigned plain content from Functional test', $resultPlain);
        self::assertStringContainsString('<!doctype html>', $resultHtml);
        self::assertStringContainsString("<html\n", $resultHtml);
        self::assertStringContainsString('</html>', $resultHtml);
        self::assertStringContainsString('Reassigned plain content from Functional test', $resultHtml);
    }

    #[Test]
    public function bodiesAreNotRecreatedOnMultipleEnsureValidityCallsWithSetSubjectInBetween(): void
    {
        $subject = new class extends FluidEmail {
            public int $countRenderContentCalled = 0;

            protected function renderContent(string $format): string
            {
                $this->countRenderContentCalled++;
                return parent::renderContent($format);
            }
        };
        $subject
            ->format(FluidEmail::FORMAT_BOTH)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->subject('Original subject')
            ->to('some-recipient@example.com');

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);

        $subject->subject('Overridden subject');

        $subject->ensureValidity();
        $resultPlain = $subject->getTextBody();
        $resultHtml = $subject->getHtmlBody();

        self::assertEquals(2, $subject->countRenderContentCalled);
        self::assertNotNull($resultPlain);
        self::assertNotNull($resultHtml);
        self::assertEquals('Overridden subject', $subject->getSubject());
    }

    #[Test]
    public function bodiesAreNotRecreatedOnMultipleEnsureValidityCallsWithAssignedValuesButManualSetTextAndHtml(): void
    {
        $subject = new class extends FluidEmail {
            public int $countRenderContentCalled = 0;

            protected function renderContent(string $format): string
            {
                $this->countRenderContentCalled++;
                return parent::renderContent($format);
            }
        };
        $subject
            ->format(FluidEmail::FORMAT_BOTH)
            ->from('benniYYYY@typo3.org')
            ->assign('content', 'Plain content from Functional test')
            ->subject('Original subject')
            ->to('some-recipient@example.com');

        $subject->ensureValidity();
        self::assertEquals(2, $subject->countRenderContentCalled);
        $text = $subject->getTextBody();
        $html = $subject->getHtmlBody();
        self::assertEquals(2, $subject->countRenderContentCalled);

        $subject->assign('content', 'Reassigned plain content from Functional test');
        $subject->text($text);
        $subject->html($html);

        $subject->ensureValidity();
        $resultPlain = $subject->getTextBody();
        $resultHtml = $subject->getHtmlBody();

        self::assertEquals(2, $subject->countRenderContentCalled);
        self::assertNotNull($resultPlain);
        self::assertNotNull($resultHtml);
        self::assertEquals($text, $resultPlain);
        self::assertStringContainsString('<!doctype html>', $resultHtml);
        self::assertStringContainsString("<html\n", $resultHtml);
        self::assertStringContainsString('</html>', $resultHtml);
        self::assertEquals($html, $resultHtml);
    }
}
