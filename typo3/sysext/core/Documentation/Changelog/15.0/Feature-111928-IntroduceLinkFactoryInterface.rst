..  include:: /Includes.rst.txt

..  _feature-111928-1797514172:

=================================================
Feature: #111928 - Introduce LinkFactoryInterface
=================================================

See :issue:`111928`

Description
===========

The new :php:`\TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface`
creates links from typolink configuration. Its methods only need the current
PSR-7 request, so calling code no longer has to create or pass a
:php:`\TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer`:

*   :php:`createLink(string $linkText, array $linkConfiguration, ServerRequestInterface $request): LinkResultInterface`
    returns the link result, or throws an
    :php:`\TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException`.
*   :php:`createUrl(array $linkConfiguration, ServerRequestInterface $request): string`
    returns the URL, or an empty string if no link could be generated.

:php:`\TYPO3\CMS\Frontend\Typolink\LinkFactory` implements the
interface. If the request carries a content object in its
`currentContentObject` attribute, its record is used to resolve stdWrap
properties such as `parameter.field`.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Service/MyService.php

    use Psr\Http\Message\ServerRequestInterface;
    use TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface;

    final readonly class MyService
    {
        public function __construct(
            private LinkFactoryInterface $linkFactory,
        ) {}

        public function getDetailUrl(int $pageId, ServerRequestInterface $request): string
        {
            return $this->linkFactory->createUrl(
                ['parameter' => 't3://page?uid=' . $pageId],
                $request,
            );
        }
    }

The interface is part of `EXT:core`, and `EXT:frontend` provides the default
implementation. Other frontends, for example a headless frontend, can provide
their own implementation to create custom links:

..  code-block:: yaml
    :caption: EXT:my_headless/Configuration/Services.yaml

    services:
      TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface:
        alias: MyVendor\MyHeadless\Link\HeadlessLinkFactory
        public: true

All code that uses the interface then creates its links with this
implementation. Links created with the methods of
:php:`\TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer`, such as
TypoScript `typolink`, still use :php:`\TYPO3\CMS\Frontend\Typolink\LinkFactory`.

Impact
======

Links can be generated through
:php:`\TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface` with the
request only, without creating a
:php:`\TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer`.

Custom frontends can replace the implementation to create their own links.

..  index:: Frontend, PHP-API, ext:core
