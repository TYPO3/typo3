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

namespace TYPO3\CMS\Core\Tests\Functional\QrCode;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\QrCode\Event\BeforeQrCodeRenderedEvent;
use TYPO3\CMS\Core\QrCode\QrCodeRenderer;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class QrCodeRendererTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    #[Test]
    public function renderReturnsSvgOfRequestedSize(): void
    {
        $svg = $this->get(QrCodeRenderer::class)->render('https://www.example.com', 256, new ServerRequest());

        self::assertStringContainsString('<svg', $svg);
        self::assertStringContainsString('width="256"', $svg);
        self::assertStringContainsString('fill="#000000"', $svg);
    }

    #[Test]
    public function renderDispatchesEventWithContentSizeAndRequest(): void
    {
        $dispatchedEvents = [];
        $this->registerListener(static function (BeforeQrCodeRenderedEvent $event) use (&$dispatchedEvents): void {
            $dispatchedEvents[] = $event;
        });
        $request = new ServerRequest('https://www.example.com/');

        $this->get(QrCodeRenderer::class)->render('https://www.example.com', 128, $request);

        self::assertCount(1, $dispatchedEvents);
        self::assertSame('https://www.example.com', $dispatchedEvents[0]->getContent());
        self::assertSame(128, $dispatchedEvents[0]->getSize());
        self::assertSame(128, $dispatchedEvents[0]->getRendererStyle()->getSize());
        self::assertSame($request, $dispatchedEvents[0]->getRequest());
        self::assertNull($dispatchedEvents[0]->getErrorCorrectionLevel());
        self::assertNull($dispatchedEvents[0]->getSvg());
    }

    #[Test]
    public function rendererStyleSetInEventIsUsedForRendering(): void
    {
        $this->registerListener(static function (BeforeQrCodeRenderedEvent $event): void {
            $event->setRendererStyle(new RendererStyle(
                $event->getSize(),
                2,
                null,
                null,
                Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(255, 0, 0))
            ));
        });

        $svg = $this->get(QrCodeRenderer::class)->render('https://www.example.com', 256, new ServerRequest());

        self::assertStringContainsString('fill="#ff0000"', $svg);
        self::assertStringNotContainsString('fill="#000000"', $svg);
    }

    #[Test]
    public function rendererStyleSetInEventKeepsRequestedSize(): void
    {
        $this->registerListener(static function (BeforeQrCodeRenderedEvent $event): void {
            $event->setRendererStyle(new RendererStyle(400));
        });

        $svg = $this->get(QrCodeRenderer::class)->render('https://www.example.com', 64, new ServerRequest());

        self::assertStringContainsString('width="64"', $svg);
        self::assertStringNotContainsString('width="400"', $svg);
    }

    #[Test]
    public function errorCorrectionLevelSetInEventIsUsedForRendering(): void
    {
        $renderer = $this->get(QrCodeRenderer::class);
        $svgWithDefaultLevel = $renderer->render('https://www.example.com', 256, new ServerRequest());
        $this->registerListener(static function (BeforeQrCodeRenderedEvent $event): void {
            $event->setErrorCorrectionLevel(ErrorCorrectionLevel::H());
        });

        $svgWithHighLevel = $renderer->render('https://www.example.com', 256, new ServerRequest());

        self::assertNotSame($svgWithDefaultLevel, $svgWithHighLevel);
    }

    #[Test]
    public function svgSetInEventSkipsRendering(): void
    {
        $this->registerListener(static function (BeforeQrCodeRenderedEvent $event): void {
            $event->setSvg('<svg data-from-listener="1"></svg>');
        });

        $svg = $this->get(QrCodeRenderer::class)->render('https://www.example.com', 256, new ServerRequest());

        self::assertSame('<svg data-from-listener="1"></svg>', $svg);
    }

    #[Test]
    public function renderThrowsExceptionOnEmptyContent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797500572);

        $this->get(QrCodeRenderer::class)->render('', 256, new ServerRequest());
    }

    #[Test]
    public function renderThrowsExceptionOnInvalidSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797500573);

        $this->get(QrCodeRenderer::class)->render('https://www.example.com', 0, new ServerRequest());
    }

    private function registerListener(\Closure $listener): void
    {
        /** @var Container $container */
        $container = $this->getContainer();
        $container->set('qr-code-renderer-test-listener', $listener);
        $container->get(ListenerProvider::class)->addListener(BeforeQrCodeRenderedEvent::class, 'qr-code-renderer-test-listener');
    }
}
