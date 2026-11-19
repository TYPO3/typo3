..  include:: /Includes.rst.txt

..  _feature-99569-1795600800:

===========================================================
Feature: #99569 - Separate label for link and input buttons
===========================================================

See :issue:`99569`

Description
===========

The document header buttons
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton` and
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\InputButton`
used their title as visible text when label text is enabled. A short visible
text therefore meant losing the more descriptive title.

Both button types now provide :php:`setLabel()` and :php:`getLabel()`, as
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton`
already does. The label is shown as visible text, while the title is kept in
the :html:`title` attribute as description. Without a label, the title is
shown as before.

..  code-block:: php

    $editButton = $this->componentFactory->createLinkButton()
        ->setHref($editUrl)
        ->setTitle('Edit page properties')
        ->setLabel('Edit')
        ->setShowLabelText(true)
        ->setIcon($this->iconFactory->getIcon('actions-page-open', IconSize::SMALL));

The label is also respected when the buttons are used in a
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\SplitButton`.

Impact
======

Link and input buttons can show a short visible label and keep a descriptive
title for tooltips and assistive technologies.

..  index:: Backend, PHP-API, ext:backend
