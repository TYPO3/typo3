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

namespace TYPO3\CMS\Core\QrCode\Event;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Listeners can adjust how a QR code is rendered, for example to apply the colors
 * and shapes of a corporate identity, by replacing the renderer style.
 *
 * Assigning SVG markup with setSvg() skips the rendering in TYPO3 Core altogether.
 * This allows listeners to use a different renderer, or to render the QR code
 * themselves and enrich the markup afterwards, for example with a logo.
 */
final class BeforeQrCodeRenderedEvent
{
    public function __construct(
        private readonly ServerRequestInterface $request,
        private readonly string $content,
        private readonly int $size,
        private RendererStyle $rendererStyle,
        private ?ErrorCorrectionLevel $errorCorrectionLevel = null,
        private ?string $svg = null,
    ) {}

    /**
     * The request the QR code is rendered for, in the backend or in the frontend
     */
    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    /**
     * The content encoded in the QR code, usually a URL
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * The width and height of the QR code in pixels. It is applied to the
     * renderer style after the event, so listeners cannot change it.
     */
    public function getSize(): int
    {
        return $this->size;
    }

    public function getRendererStyle(): RendererStyle
    {
        return $this->rendererStyle;
    }

    public function setRendererStyle(RendererStyle $rendererStyle): void
    {
        $this->rendererStyle = $rendererStyle;
    }

    public function getErrorCorrectionLevel(): ?ErrorCorrectionLevel
    {
        return $this->errorCorrectionLevel;
    }

    public function setErrorCorrectionLevel(?ErrorCorrectionLevel $errorCorrectionLevel): void
    {
        $this->errorCorrectionLevel = $errorCorrectionLevel;
    }

    public function getSvg(): ?string
    {
        return $this->svg;
    }

    /**
     * Set the final SVG markup. TYPO3 Core then skips rendering the QR code itself.
     */
    public function setSvg(?string $svg): void
    {
        $this->svg = $svg;
    }
}
