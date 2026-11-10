..  include:: /Includes.rst.txt

..  _important-111391-1794332636:

==================================================================================
Important: #111391 - Missing labels without LLL: prefix resolve to an empty string
==================================================================================

See :issue:`111391`

Description
===========

The `LLL:` prefix of a label reference is optional, so translation domain
references like `my_extension.messages:my_label` can be written without it.
When the referenced label did not exist,
:php:`\TYPO3\CMS\Core\Localization\LanguageService->sL()` returned an empty
string for a reference with the prefix, but the reference itself for a
reference without the prefix. A TCA field description pointing to a missing
label was therefore shown as `my_extension.messages:my_label`, but stayed empty
when written as `LLL:my_extension.messages:my_label`.

A missing label now results in an empty string in both cases, as long as the
reference points to an existing language file or translation domain. This also
applies to file references without the `LLL:` prefix, such as
`EXT:my_extension/Resources/Private/Language/locallang.xlf:my_label`.

A string with a colon that does not point to a language file, such as
`Note: read this first`, is still returned as it is.

Code that relied on the reference being returned for a missing label, for
example to detect missing labels, should use
:php:`\TYPO3\CMS\Core\Localization\LanguageService->label()` instead, which
returns :php:`null` for a missing label.

..  index:: PHP-API, TCA, ext:core
