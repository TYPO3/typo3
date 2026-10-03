..  include:: /Includes.rst.txt

..  _feature-87694-1791013835:

===================================================
Feature: #87694 - Identifiers for DocHeader buttons
===================================================

See :issue:`87694`

Description
===========

Buttons of the backend module document header can now carry an identifier.
Listeners of the PSR-14 event
:php-short:`\TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent`
use it to find, replace or remove a specific button, instead of relying on its
array position or on details like its CSS classes.

The identifier is a property of the button. It is provided by the new optional
interface
:php:`\TYPO3\CMS\Backend\Template\Components\Buttons\IdentifiableButtonInterface`
and the trait :php:`IdentifiableButtonTrait`, which are implemented by
:php:`AbstractButton` (and therefore :php:`LinkButton`, :php:`InputButton` and
:php:`SplitButton`), :php:`GenericButton`, :php:`DropDownButton`,
:php:`FullyRenderedButton` and :php:`ShortcutButton`:

..  code-block:: php

    $exportButton = $this->componentFactory->createLinkButton()
        ->setIdentifier('export')
        ->setHref($exportUrl)
        ->setTitle('Export')
        ->setIcon($this->iconFactory->getIcon('actions-download', IconSize::SMALL));
    $view->addButtonToButtonBar($exportButton, ButtonBar::BUTTON_POSITION_LEFT, 2);

The event provides the following new methods:

*   :php:`hasButton(string $identifier): bool`
*   :php:`getButton(string $identifier): ?ButtonInterface`
*   :php:`removeButton(string $identifier): void`
*   :php:`replaceButton(string $identifier, ButtonInterface $button): void`
    replaces the button at its current position and takes over the identifier.
    Like :php:`ButtonBar::addButton()` it requires a valid button and clones
    it, but a :php:`PositionInterface` is ignored.

Identifiers are not unique. If several buttons share an identifier,
:php:`getButton()` and :php:`replaceButton()` use the first one,
:php:`removeButton()` removes all of them.

Identifiers are scoped to the button bar, but listeners are called for every
backend module. A listener must therefore make sure it handles the intended
module, for example by checking the route:

..  code-block:: php

    use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    final class MyButtonBarListener
    {
        #[AsEventListener]
        public function __invoke(ModifyButtonBarEvent $event): void
        {
            $route = $event->getRequest()->getAttribute('route');
            if ($route?->getOption('_identifier') !== 'record_edit') {
                return;
            }
            if ($event->hasButton('new')) {
                $event->replaceButton('new', $this->createMyNewButton());
            }
            $event->removeButton('duplicate');
        }
    }

The record editing form registers its buttons with the identifiers
:php:`close`, :php:`save`, :php:`view`, :php:`new`, :php:`duplicate`,
:php:`delete`, :php:`columnsOnly`, :php:`history`, :php:`info` and
:php:`openInNewWindow`.

Impact
======

Extensions can reliably modify specific buttons of the document header. The
structure of the button array is unchanged, existing listeners keep working.

..  index:: Backend, PHP-API, ext:backend
