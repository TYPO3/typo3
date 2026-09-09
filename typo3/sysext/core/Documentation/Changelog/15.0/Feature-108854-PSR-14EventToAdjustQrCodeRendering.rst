..  include:: /Includes.rst.txt

..  _feature-108854-1788989631:

===========================================================
Feature: #108854 - PSR-14 event to adjust QR code rendering
===========================================================

See :issue:`108854`

Description
===========

QR codes are now rendered by the new service
:php:`\TYPO3\CMS\Core\QrCode\QrCodeRenderer`. The TYPO3 backend uses it for
the QR codes of preview URLs and redirects, including their SVG and PNG
download. Extensions can use it to render QR codes as well, for example in a
content element in the frontend.

Before a QR code is rendered, the new PSR-14 event
:php:`\TYPO3\CMS\Core\QrCode\Event\BeforeQrCodeRenderedEvent` is
dispatched. Listeners can adjust the colors and shapes of the QR code, for
example to follow a corporate identity, or take over the rendering completely.
The same listener applies to all QR codes rendered by the service.

The event provides the following methods:

*   :php:`getRequest()`: Returns the current request, which gives access to
    further context such as the backend user or, in the frontend, the site
*   :php:`getContent()`: Returns the encoded content, usually a URL
*   :php:`getSize()`: Returns the width and height of the QR code in pixels
*   :php:`getRendererStyle()` and :php:`setRendererStyle()`: Read and replace
    the :php:`BaconQrCode\Renderer\RendererStyle\RendererStyle` used for
    rendering
*   :php:`getErrorCorrectionLevel()` and :php:`setErrorCorrectionLevel()`:
    Read and set the error correction level
*   :php:`getSvg()` and :php:`setSvg()`: Read and set the SVG markup

The size of the QR code is applied to the renderer style after the event, so
the size chosen by the editor or the extension is always kept.

The backend requests QR codes without a page ID, therefore the :php:`site`
attribute of the request is a :php:`NullSite` there. Listeners that need to
vary the result per site can match the encoded content against the base URLs
of the configured sites.

The QR code shown when setting up the multi-factor authentication provider
"Time-based one-time password" is not rendered by the service and does not
dispatch the event, as its content contains the secret of the backend user.

Using the service
-----------------

The service is injected like any other service:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Controller/QrCodeController.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\Controller;

    use Psr\Http\Message\ResponseInterface;
    use TYPO3\CMS\Core\QrCode\QrCodeRenderer;
    use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

    final class QrCodeController extends ActionController
    {
        public function __construct(
            private readonly QrCodeRenderer $qrCodeRenderer,
        ) {}

        public function showAction(): ResponseInterface
        {
            $this->view->assign(
                'qrCode',
                $this->qrCodeRenderer->render('https://example.com/', 256, $this->request)
            );
            return $this->htmlResponse();
        }
    }

The returned SVG markup is output with :html:`<f:format.raw>` in the template.

Adjusting the QR code
---------------------

Replacing the renderer style is the common case: colors and shapes are
adjusted while TYPO3 keeps rendering the QR code itself.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/QrCodeStyleEventListener.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\EventListener;

    use BaconQrCode\Renderer\Color\Rgb;
    use BaconQrCode\Renderer\Eye\SimpleCircleEye;
    use BaconQrCode\Renderer\Module\RoundnessModule;
    use BaconQrCode\Renderer\RendererStyle\EyeFill;
    use BaconQrCode\Renderer\RendererStyle\Fill;
    use BaconQrCode\Renderer\RendererStyle\Gradient;
    use BaconQrCode\Renderer\RendererStyle\GradientType;
    use BaconQrCode\Renderer\RendererStyle\RendererStyle;
    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\QrCode\Event\BeforeQrCodeRenderedEvent;

    final class QrCodeStyleEventListener
    {
        #[AsEventListener('my-extension/qr-code-style')]
        public function applyCorporateIdentity(BeforeQrCodeRenderedEvent $event): void
        {
            $orange = new Rgb(255, 135, 0);
            $crimson = new Rgb(200, 30, 90);
            $eyeFill = new EyeFill($orange, $crimson);

            $event->setRendererStyle(new RendererStyle(
                $event->getSize(),
                2,
                new RoundnessModule(RoundnessModule::STRONG),
                SimpleCircleEye::instance(),
                Fill::withForegroundGradient(
                    new Rgb(255, 255, 255),
                    new Gradient($orange, $crimson, GradientType::DIAGONAL()),
                    $eyeFill,
                    $eyeFill,
                    $eyeFill
                )
            ));
        }
    }

Assigning markup with :php:`setSvg()` makes TYPO3 skip its own rendering. This
is meant for everything the renderer style cannot express, for example placing
a logo in the center of the QR code, and for using a completely different
renderer. The QR code is still rendered only once.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/QrCodeLogoEventListener.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\EventListener;

    use BaconQrCode\Common\ErrorCorrectionLevel;
    use BaconQrCode\Encoder\Encoder;
    use BaconQrCode\Renderer\Image\SvgImageBackEnd;
    use BaconQrCode\Renderer\ImageRenderer;
    use BaconQrCode\Writer;
    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\QrCode\Event\BeforeQrCodeRenderedEvent;
    use TYPO3\CMS\Core\Utility\GeneralUtility;

    final class QrCodeLogoEventListener
    {
        #[AsEventListener('my-extension/qr-code-logo', after: 'my-extension/qr-code-style')]
        public function addLogo(BeforeQrCodeRenderedEvent $event): void
        {
            $renderer = new ImageRenderer(
                $event->getRendererStyle()->withSize($event->getSize()),
                new SvgImageBackEnd()
            );
            $svg = new Writer($renderer)->writeString(
                $event->getContent(),
                Encoder::DEFAULT_BYTE_MODE_ENCODING,
                ErrorCorrectionLevel::H()
            );
            $event->setSvg(str_replace('</svg>', $this->getLogoMarkup($event->getSize()) . '</svg>', $svg));
        }

        private function getLogoMarkup(int $size): string
        {
            $logoSize = (int)round($size / 5);
            $position = (int)round(($size - $logoSize) / 2);
            return sprintf(
                '<rect x="%1$d" y="%1$d" width="%2$d" height="%2$d" fill="#ffffff"/>'
                . '<image href="%3$s" x="%1$d" y="%1$d" width="%2$d" height="%2$d"/>',
                $position,
                $logoSize,
                'data:image/svg+xml;base64,' . base64_encode((string)file_get_contents(
                    GeneralUtility::getFileAbsFileName('EXT:my_extension/Resources/Public/Images/Logo.svg')
                ))
            );
        }
    }

A logo covers part of the QR code, so a higher error correction level such as
:php:`ErrorCorrectionLevel::H()` keeps the code readable. The logo is embedded
as data URI, because an SVG shown as image does not load external files.

Impact
======

Extensions can render QR codes with :php:`QrCodeRenderer`, and adapt all QR
codes rendered by it, in the backend and in the frontend, to their own
corporate identity, or take over the rendering completely.

..  index:: Backend, Frontend, PHP-API, ext:core
