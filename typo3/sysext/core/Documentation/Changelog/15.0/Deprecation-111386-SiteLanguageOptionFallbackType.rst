..  include:: /Includes.rst.txt

..  _deprecation-111386-1794243726:

========================================================
Deprecation: #111386 - Site language option fallbackType
========================================================

See :issue:`111386`

Description
===========

The option :yaml:`fallbackType` of a site language has been deprecated in
favor of :yaml:`languageMode`, see :ref:`feature-111386-1794243726`.

The method
:php:`\TYPO3\CMS\Core\Site\Entity\SiteLanguage->getFallbackType()` has been
deprecated in favor of :php:`SiteLanguage->getLanguageMode()` and
:php:`SiteLanguage->getFallbackLanguageIds()`.

Impact
======

A site language with :yaml:`fallbackType` but without :yaml:`languageMode`
triggers a deprecation level log entry when the site configuration is read.
:yaml:`fallbackType` is ignored if :yaml:`languageMode` is set.

Calling :php:`SiteLanguage->getFallbackType()` triggers a deprecation level log
entry. Until its removal, the method returns the former fallback type that
matches the language mode and the fallback chain: :php:`'free'`,
:php:`'fallback'` for the language mode :yaml:`overlays` with :yaml:`0` in the
fallback chain, and :php:`'strict'` otherwise. The TypoScript data
:typoscript:`siteLanguage:fallbackType` returns the same value.

Affected installations
======================

TYPO3 installations with site configurations that use :yaml:`fallbackType`
for a site language other than the default language. The status report in the
backend module :guilabel:`System > Reports` lists these site languages.

TYPO3 installations with extensions that call
:php:`SiteLanguage->getFallbackType()` or use the TypoScript data
:typoscript:`siteLanguage:fallbackType`. The extension scanner reports usages
of the method as weak match.

Migration
=========

Open and save the site configuration in the site module, which stores
:yaml:`languageMode` instead of :yaml:`fallbackType`. Alternatively, replace
:yaml:`fallbackType` in the configuration file, according to the conversion
described in :ref:`breaking-111386-1794243726`:

..  code-block:: yaml
    :caption: Before

    languages:
      - languageId: 1
        fallbackType: strict
        fallbacks: '2'

..  code-block:: yaml
    :caption: After

    languages:
      - languageId: 1
        languageMode: overlays
        fallbacks: '2'

Replace :php:`SiteLanguage->getFallbackType()` with
:php:`SiteLanguage->getLanguageMode()`, which returns a
:php:`\TYPO3\CMS\Core\Site\LanguageMode` enum, and check
:php:`SiteLanguage->getFallbackLanguageIds()` for the default language
:php:`0` where needed. Replace :typoscript:`siteLanguage:fallbackType` with
:typoscript:`siteLanguage:languageMode`.

..  index:: Frontend, Backend, YAML, PartiallyScanned, ext:core
