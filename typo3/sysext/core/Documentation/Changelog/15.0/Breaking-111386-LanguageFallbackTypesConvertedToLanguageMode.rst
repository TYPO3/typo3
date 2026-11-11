..  include:: /Includes.rst.txt

..  _breaking-111386-1794243726:

=====================================================================
Breaking: #111386 - Language fallback types converted to languageMode
=====================================================================

See :issue:`111386`

Description
===========

The option :yaml:`fallbackType` of a site language is replaced by
:yaml:`languageMode`, see :ref:`feature-111386-1794243726` and
:ref:`deprecation-111386-1794243726`. The fallback types :yaml:`strict` and
:yaml:`fallback` both used overlays and only differed in whether untranslated
content elements were shown in the default language. With the language mode
:yaml:`overlays`, the fallback chain decides this: :yaml:`0` in the chain means
"fall back to the default language".

A site language without :yaml:`languageMode` is converted when the site
configuration is read. No configuration files are written. The site module
shows such a site language already converted, and stores
:yaml:`languageMode` instead of :yaml:`fallbackType` when it is saved.

The fallback chain is adapted where needed, so that translated pages are
rendered as before:

..  list-table::
    :header-rows: 1
    :widths: 30 30 40

    *   - Configuration
        - Converted to
        - Change
    *   - :yaml:`strict`, chain without :yaml:`0`
        - :yaml:`overlays`, chain unchanged
        - None
    *   - :yaml:`fallback`, chain with :yaml:`0`
        - :yaml:`overlays`, chain unchanged
        - None
    *   - :yaml:`fallback`, chain without :yaml:`0`, also with empty
          :yaml:`fallbacks`
        - :yaml:`overlays`, :yaml:`0` is appended
        - Untranslated pages are rendered with the content of the default
          language instead of "page not found". Links to these pages were
          already generated.
    *   - :yaml:`strict`, chain with :yaml:`0`
        - :yaml:`overlays`, :yaml:`0` is removed
        - Untranslated pages result in "page not found" instead of being
          rendered. Links to these pages were already not generated.
    *   - :yaml:`free`, chain without languages
        - :yaml:`free`
        - None
    *   - :yaml:`free`, chain with languages
        - :yaml:`free`, the chain is not used
        - Untranslated pages result in "page not found" instead of being
          rendered with the content of a language of the chain.

A site language without :yaml:`languageMode` and :yaml:`fallbackType` uses
:yaml:`overlays` with the fallback chain as configured. Before, it used
:yaml:`strict`. An unknown value of :yaml:`fallbackType` is handled as
:yaml:`overlays` with the fallback chain as configured. Before, only records
of the default language were shown.

Impact
======

Site languages with :yaml:`fallbackType: fallback` and without :yaml:`0` in the
fallback chain render untranslated pages with the content of the default
language instead of "page not found".

Site languages with :yaml:`fallbackType: strict` and :yaml:`0` in the fallback
chain return "page not found" for untranslated pages instead of rendering them.

Site languages with :yaml:`fallbackType: free` and a fallback chain return
"page not found" for untranslated pages instead of rendering them in a
language of the chain. The same applies to :yaml:`languageMode: free`: the
fallback chain is only used with :yaml:`languageMode: overlays`.

Page links follow the rendering of the target page: a page is linked if it is
rendered in the target language. Before, site languages with :yaml:`strict`
did not link untranslated pages, also if they were rendered in the default
language, while other site languages linked pages that resulted in
"page not found", for example pages with the page setting "Hide page if no
translation for current language exists" that were only translated into a
language of the fallback chain.

The default language ends the fallback chain at its position. Before, the
languages listed after :yaml:`0` were still used for page properties and for
records, for example language 2 with :yaml:`fallbacks: 0,2`: an untranslated
page showed the title of language 2 with the content of the default language,
and an untranslated record on a translated page was shown in language 2.
Now, languages after :yaml:`0` are not used.

Extbase repositories follow the fallback chain for records. Before, Extbase
only selected records of the content language for :yaml:`strict`, while
TypoScript used the fallback chain.

The following combinations cannot be configured anymore:

*   Untranslated pages result in "page not found", while untranslated
    content elements on translated pages are shown in the default language
    (before: :yaml:`fallback` without :yaml:`0`).
*   Untranslated pages are rendered with the content of the default language,
    while untranslated content elements on translated pages are hidden
    (before: :yaml:`strict` with :yaml:`0`).
*   The fallback chain only applies to pages, while content elements are only
    shown in their own language (before: :yaml:`free` with a fallback chain).

Affected installations
======================

TYPO3 installations with site languages using :yaml:`fallbackType: strict` with
:yaml:`0` in :yaml:`fallbacks`, :yaml:`fallbackType: fallback` without
:yaml:`0` in :yaml:`fallbacks`, or :yaml:`fallbackType: free` with
:yaml:`fallbacks`.

TYPO3 installations with Extbase plugins on site languages using
:yaml:`fallbackType: strict` with a fallback chain.

Migration
=========

No migration is needed for site languages with :yaml:`fallbackType: strict`
without :yaml:`0` in the fallback chain, with :yaml:`fallbackType: fallback`
with :yaml:`0` in the fallback chain, and with :yaml:`fallbackType: free`
without a fallback chain. Their configuration should still be migrated to
:yaml:`languageMode`, see :ref:`deprecation-111386-1794243726`.

The status report in the backend module :guilabel:`System > Reports` lists all
site languages that still use :yaml:`fallbackType` in their configuration file,
with the converted configuration and whether the behavior changes.

For the other site languages, check the changed behavior described above, and
update the site configuration, either in the site module or in the file:

..  code-block:: yaml
    :caption: Before

    languages:
      - languageId: 1
        fallbackType: fallback
        fallbacks: ''

..  code-block:: yaml
    :caption: After

    languages:
      - languageId: 1
        languageMode: overlays
        fallbacks: '0'

To keep untranslated pages from being rendered in single places, use the page
setting "Hide page if no translation for current language exists".

..  index:: Frontend, Backend, YAML, NotScanned, ext:core
