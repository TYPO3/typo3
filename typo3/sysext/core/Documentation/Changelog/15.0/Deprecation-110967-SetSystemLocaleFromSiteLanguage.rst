..  include:: /Includes.rst.txt

..  _deprecation-110967-1791466022:

=================================================================
Deprecation: #110967 - Locales::setSystemLocaleFromSiteLanguage()
=================================================================

See :issue:`110967`

Description
===========

The method
:php:`\TYPO3\CMS\Core\Localization\Locales::setSystemLocaleFromSiteLanguage()`
has been marked as deprecated and will be removed in TYPO3 v16.0.

On every frontend request, TYPO3 called this method to change the locale of
the PHP process (:php:`LC_COLLATE`, :php:`LC_CTYPE`, :php:`LC_MONETARY` and
:php:`LC_TIME`) to the locale of the current site language. The locale of a
PHP process is shared by all threads. On thread-based runtimes such as
FrankenPHP, one request can therefore change the locale of another request
that runs at the same time. In long-running worker processes, the locale also
carries over to the next request.

TYPO3 Core no longer depends on the process locale. The following
functionality now uses the locale of the current site language explicitly:

*  TypoScript :typoscript:`stdWrap.strftime` and :typoscript:`stdWrap.bytes`
*  The file size in the search results of EXT:indexed_search and in the error
   messages of the file size validators of Extbase and EXT:form

These now produce localized output even if the locale of the site language is
not installed on the server.

The select ViewHelpers already sort with :php:`\Collator`, see
:ref:`feature-111408-1786465980`.

:php:`\TYPO3\CMS\Core\Utility\GeneralUtility::formatSize()` has a new optional
argument :php:`$locale`, which defines the decimal separator. Without it, the
decimal separator is derived from the locale currently set for the PHP
process.

During the deprecation period, TYPO3 Core still sets the process locale on
every frontend request, so third-party code that depends on it keeps working.
This will stop with TYPO3 v16.0.

Impact
======

Calling the method triggers a PHP :php:`E_USER_DEPRECATED` error.

Affected installations
======================

Installations with extensions that call the method are affected. The extension
scanner reports such usages as a strong match.

Installations with extensions that rely on the process locale being set to the
site language are also affected. Typical examples are :php:`strftime()`,
:php:`setlocale(LC_*, '0')`, :php:`localeconv()`, :php:`strcoll()` or sorting
with :php:`SORT_LOCALE_STRING`. These usages cannot be detected automatically.
They keep working in TYPO3 v15 and need to be migrated before TYPO3 v16.

Migration
=========

Remove calls to the method. Read the locale from the site language of the
current request and pass it explicitly to the functionality that needs it.

Setting the process locale
--------------------------

Before:

..  code-block:: php

    use TYPO3\CMS\Core\Localization\Locales;

    $siteLanguage = $request->getAttribute('language');
    Locales::setSystemLocaleFromSiteLanguage($siteLanguage);
    $formatted = strftime('%A, %d. %B %Y', $timestamp);

After:

..  code-block:: php

    use TYPO3\CMS\Core\Localization\DateFormatter;

    $locale = $request->getAttribute('language')->getLocale();
    $formatted = (new DateFormatter())->strftime(
        '%A, %d. %B %Y',
        $timestamp,
        $locale
    );

Sorting with the locale
-----------------------

Before:

..  code-block:: php

    asort($items, SORT_LOCALE_STRING);

After:

..  code-block:: php

    $locale = $request->getAttribute('language')->getLocale();
    (new \Collator($locale->getName()))->asort($items, \Collator::SORT_STRING);

Formatting numbers
------------------

Before:

..  code-block:: php

    $separator = localeconv()['decimal_point'];
    $formatted = number_format($number, 2, $separator, '');

After:

..  code-block:: php

    $locale = $request->getAttribute('language')->getLocale();
    $formatter = new \NumberFormatter(
        $locale->getName(),
        \NumberFormatter::DECIMAL
    );
    $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 2);
    $formatter->setAttribute(\NumberFormatter::GROUPING_USED, 0);
    $formatted = $formatter->format($number);

Formatting file sizes
---------------------

Before:

..  code-block:: php

    use TYPO3\CMS\Core\Utility\GeneralUtility;

    $size = GeneralUtility::formatSize($bytes);

After:

..  code-block:: php

    use TYPO3\CMS\Core\Utility\GeneralUtility;

    $locale = $request->getAttribute('language')->getLocale();
    $size = GeneralUtility::formatSize($bytes, locale: $locale);

..  index:: Fluid, Frontend, PHP-API, TypoScript, PartiallyScanned, ext:core
