.. include:: /Includes.rst.txt

.. _feature-109209-1794680297:

=======================================================================
Feature: #109209 - Introduce PSR-14 event after user TSconfig is loaded
=======================================================================

See :issue:`109209`

Description
===========

The new PSR-14 event
:php:`\TYPO3\CMS\Core\TypoScript\IncludeTree\Event\AfterUserTsConfigLoadedEvent`
is dispatched after the user TSconfig of a backend user has been collected from
all sources, in this order:

#.  TSconfig added by
    :php:`\TYPO3\CMS\Core\TypoScript\IncludeTree\Event\BeforeLoadedUserTsConfigEvent`
#.  :file:`Configuration/user.tsconfig` files of all active extensions
#.  TSconfig of the backend user groups of the user
#.  TSconfig of the backend user

TSconfig added by a listener is evaluated last. It can therefore extend or
override any configuration of the sources above, for example by using
operators such as :typoscript:`addToList()` or :typoscript:`removeFromList()`.
This is the user TSconfig counterpart of
:php:`\TYPO3\CMS\Core\TypoScript\IncludeTree\Event\ModifyLoadedPageTsConfigEvent`.

The event provides the following methods:

`getTsConfig()`
    Returns the collected TSconfig strings of all sources, in the order they
    are evaluated.

`addTsConfig()`
    Adds a TSconfig string, which is evaluated after all collected TSconfig.

`setTsConfig()`
    Replaces all collected TSconfig strings.

In contrast to
:php-short:`\TYPO3\CMS\Core\TypoScript\IncludeTree\Event\BeforeLoadedUserTsConfigEvent`,
the result of this event is not cached, and the event is dispatched every time
the user TSconfig of a backend user is built.

Example
=======

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/AddDoktypesToPageTreeDragArea.php

    namespace MyVendor\MyExtension\EventListener;

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\TypoScript\IncludeTree\Event\AfterUserTsConfigLoadedEvent;

    final class AddDoktypesToPageTreeDragArea
    {
        #[AsEventListener]
        public function __invoke(AfterUserTsConfigLoadedEvent $event): void
        {
            $event->addTsConfig(
                'options.pageTree.doktypesToShowInNewPageDragArea := addToList(116)'
            );
        }
    }

Impact
======

Extensions can modify the fully assembled user TSconfig of a backend user,
including the TSconfig of backend user groups and the backend user itself.

.. index:: Backend, PHP-API, TSConfig, ext:core
