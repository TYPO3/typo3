..  include:: /Includes.rst.txt

..  _feature-111761-1796725278:

===========================================================
Feature: #111761 - Native support for language Somali added
===========================================================

See :issue:`111761`

Description
===========

TYPO3 now supports Somali. Somali is an official language of Somalia, and it
is spoken in Djibouti, Ethiopia, and Kenya.

The ISO 639-1 code for Somali is `so`, which is how TYPO3 accesses the
language internally.

Impact
======

A site language with a Somali locale, such as `so_SO.UTF-8`, now uses the
labels of translation files with the `so` prefix, such as
`so.locallang.xlf`. Before, the frontend rendered all labels of such a
site language in English, unless the locale was registered in
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['localization']['locales']['user']`.

The backend interface can also be switched to Somali. It shows English labels
until a Somali translation exists on Crowdin. TYPO3 then fetches it like any
other language pack.

..  index:: Backend, Frontend, ext:core
