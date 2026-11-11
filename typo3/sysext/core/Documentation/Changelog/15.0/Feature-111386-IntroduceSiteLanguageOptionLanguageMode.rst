..  include:: /Includes.rst.txt

..  _feature-111386-1794243726:

==============================================================
Feature: #111386 - Introduce site language option languageMode
==============================================================

See :issue:`111386`

Description
===========

The new option :yaml:`languageMode` of a site language has two values:

:yaml:`overlays`
    Translations are overlays of records in the default language. The
    fallback chain of the site language decides for pages, content elements
    and links alike.

:yaml:`free`
    No overlays. Records are shown as they are stored in a language. The
    fallback chain is not used.

..  code-block:: yaml
    :caption: config/sites/<identifier>/config.yaml

    languages:
      - languageId: 1
        title: Deutsch
        languageMode: overlays
        fallbacks: '2,0'

The option replaces :yaml:`fallbackType`, see
:ref:`deprecation-111386-1794243726`. A site language without
:yaml:`languageMode` and without :yaml:`fallbackType` uses :yaml:`overlays`.

The following sections describe how languages are handled in the frontend.
They are meant as the reference for future changes in this area.

Overlays and free mode
----------------------

..  list-table::
    :header-rows: 1
    :widths: 25 40 35

    *   -
        - :yaml:`overlays`
        - :yaml:`free`
    *   - Records that are selected
        - Records in the default language and records for all languages
          (:sql:`-1`), overlaid with their translation. In addition, records
          of the content language without a record in the default language.
        - Records of the content language and records for all languages
          (:sql:`-1`), as they are stored.
    *   - How a translation is found
        - Via the translation pointer (see below), in the content language
          first, then in the languages of the fallback chain.
        - Not used.
    *   - Untranslated record of the default language
        - Shown in the default language if :yaml:`0` is part of the fallback
          chain, otherwise not shown.
        - Not shown.
    *   - Translation of a hidden or deleted default language record
        - Not shown.
        - Shown.
    *   - Hidden translation of a visible default language record
        - Handled like a missing translation (see below).
        - Not shown.
    *   - Overlay type of
          :php:`\TYPO3\CMS\Core\Context\LanguageAspect`
        - :php:`OVERLAYS_MIXED` if :yaml:`0` is part of the fallback chain,
          otherwise :php:`OVERLAYS_ON_WITH_FLOATING`.
        - :php:`OVERLAYS_OFF`

Both modes apply to TypoScript (for example :typoscript:`CONTENT` and
:typoscript:`RECORDS`), the Record API and Extbase repositories in the same
way.

Pages are always translated via overlays, in both modes. In free mode, a page
that is not translated into the requested language results in "page not
found".

The fallback chain
------------------

The fallback chain (:yaml:`fallbacks`) is an ordered list of language ids
that are used if a translation into the requested language does not exist.
It is only used in overlays mode.

The order matters, also for :yaml:`0`: the default language ends the chain at
its position. Languages after :yaml:`0` are never used, neither for pages nor
for content elements and other records. With :yaml:`fallbacks: 2,0`, a
translation into language 2 is used before the default language, with
:yaml:`fallbacks: 0,2`, language 2 is never used.

Pages, in overlays mode:

#.  If the page is translated into the requested language, it is rendered in
    this language.
#.  Otherwise, the languages of the chain are checked in their order. The
    first language the page is translated into becomes the content language:
    the page is rendered with the content of that language.
#.  If :yaml:`0` is reached in the chain, the page is rendered with the
    content of the default language.
#.  If no language of the chain applies, "page not found" is returned.

Content elements and other records, in overlays mode: the translation into
the content language is used. Otherwise, a translation into a language of the
fallback chain is used, in the order of the chain. If :yaml:`0` is reached in
the chain, the record of the default language is used. If the chain does not
contain :yaml:`0`, the record is not shown.

A translation that is not visible is handled like a translation that does
not exist, for pages and records alike: the fallback chain continues with the
next language. A translation is not visible if it is hidden, if its start
time is not reached or its end time is passed, or, for records, if it is
restricted to frontend user groups the visitor is not a member of. The
frontend user groups of a page translation are not evaluated: access is
decided by the page in the default language, whose frontend user groups are
synchronized to its translations.

Page links and menus: a page is linked and shown in menus if it would be
rendered according to the rules for pages above. The page settings described
in "Page settings: pages.l18n_cfg" apply in addition.

Language, translation pointer and translation source
----------------------------------------------------

Records of tables that support translations have up to three fields for
it, configured in the :php:`ctrl` section of their TCA:

:php:`languageField` (usually :sql:`sys_language_uid`)
    *   :sql:`0`: the default language.
    *   :sql:`> 0`: the id of a language of the site.
    *   :sql:`-1`: all languages. The record is shown in every language and is
        never overlaid. Its translation pointer is always :sql:`0`.

:php:`transOrigPointerField` (:sql:`l10n_parent` for pages, :sql:`l18n_parent`
for content elements), the translation pointer
    *   :sql:`0` for records in the default language and records for all
        languages.
    *   :sql:`0` for a record in another language: the record has no record in
        the default language. Editors create such records with "Copy" in the
        localization wizard, or directly in that language. These records are
        shown in both modes.
    *   :sql:`> 0`: the uid of the record in the default language that this
        record translates. Editors create such records with "Translate". The
        pointer always refers to the record in the default language, never
        to another translation. In overlays mode, this is how a translation
        is found.

:php:`translationSource` (:sql:`l10n_source`)
    The record a translation was created from: the record in the default
    language, or a translation into another language, for example when
    translating from English into German (Switzerland). It is used in the
    backend, for example to detect untranslated records, and is not used for
    the frontend rendering.

Where the default language is required
--------------------------------------

*   **Pages:** every page has a record in the default language. A translation
    of a page is a record with :sql:`l10n_parent` pointing to it. The page
    tree, the rootline, and the :sql:`pid` of subpages and of content elements
    always refer to the uid of the page in the default language, also for
    content elements in a translation. A page that should not be available in
    the default language still needs this record; see
    "Page settings: pages.l18n_cfg".
*   **Records in overlays mode:** a translation is an overlay of a record in
    the default language. If that record is hidden, deleted or not visible in
    a workspace, its translations are not shown either. Records without a
    record in the default language are shown as they are.
*   **Records in free mode:** no record in the default language is needed.

Page settings: pages.l18n_cfg
-----------------------------

The field "Localization settings" (:sql:`pages.l18n_cfg`) is set on the page
in the default language and applies to all its translations, in both modes,
on top of the fallback chain:

"Hide default language of page"
    The page is not available in the default language: "page not found", not
    shown in menus, not linked. This is how a page is limited to its
    translations, as a page always needs a record in the default language.

"Hide page if no translation for current language exists"
    The page is not available in a language it is not translated into, even
    if the fallback chain would find a translation in another language or
    contains :yaml:`0`. If the global option
    :php:`$GLOBALS['TYPO3_CONF_VARS']['FE']['hidePagesIfNotTranslatedByDefault']`
    is enabled, the meaning is inverted and the checkbox is labeled "Show page
    even if no translation exists".

Page module
-----------

The page module shows for each page and language how its content elements are
stored, based on the translation pointer:

*   "connected": all content elements of the language are translations
    (:sql:`l18n_parent > 0`). New content elements are created by translating
    content elements of the default language.
*   "free": the content elements of the language have no record in the default
    language (:sql:`l18n_parent = 0`).
*   "mixed": both. The page module shows the warning "Inconsistent content
    detected" and highlights the affected content elements.

The Page TSconfig option :typoscript:`mod.web_layout.allowInconsistentLanguageHandling = 1`
hides this warning and allows creating new content elements in a connected
language.

These states describe how records are stored, while the language mode of the
site language describes how they are rendered. In overlays mode, both
translations and records without a record in the default language are
rendered, so "mixed" content is shown completely. In free mode, all records
stored in the language are rendered, including translations.

Impact
======

The language handling of a site language is configured with the language
mode, :yaml:`overlays` or :yaml:`free`, and the fallback chain. The site module
offers the option "Language Mode" instead of "Fallback Type". Pages, content
elements, page links and menus follow the same rules, in TypoScript, the Record
API and Extbase alike.

:php:`\TYPO3\CMS\Core\Site\Entity\SiteLanguage->getLanguageMode()` returns the
language mode as :php:`\TYPO3\CMS\Core\Site\LanguageMode` enum, and
:typoscript:`siteLanguage:languageMode` is available in TypoScript.

Site languages without :yaml:`languageMode` but with one of the former fallback
types :yaml:`strict`, :yaml:`fallback` or :yaml:`free` are converted, see
:ref:`breaking-111386-1794243726`.

..  index:: Frontend, Backend, YAML, ext:core
