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

namespace TYPO3\CMS\Core\QrCode;

use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\QrCode\Event\BeforeQrCodeRenderedEvent;

/**
 * Renders a QR code as SVG markup. Listeners to BeforeQrCodeRenderedEvent can
 * adjust the result, in the backend as well as in the frontend.
 */
#[Autoconfigure(public: true)]
final readonly class QrCodeRenderer
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param int $size Width and height of the QR code in pixels
     */
    public function render(string $content, int $size, ServerRequestInterface $request): string
    {
        if ($content === '') {
            throw new \InvalidArgumentException('Content of the QR code must not be empty.', 1797500572);
        }
        if ($size < 1) {
            throw new \InvalidArgumentException('Size of the QR code must be a positive number, ' . $size . ' given.', 1797500573);
        }
        $event = $this->eventDispatcher->dispatch(
            new BeforeQrCodeRenderedEvent($request, $content, $size, new RendererStyle($size, 2))
        );
        if ($event->getSvg() !== null) {
            return $event->getSvg();
        }
        $renderer = new ImageRenderer($event->getRendererStyle()->withSize($size), new SvgImageBackEnd());
        return new Writer($renderer)->writeString($content, Encoder::DEFAULT_BYTE_MODE_ENCODING, $event->getErrorCorrectionLevel());
    }
}
