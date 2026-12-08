..  include:: /Includes.rst.txt

..  _feature-111762-1796725573:

============================================================
Feature: #111762 - Native support for language Amharic added
============================================================

See :issue:`111762`

Description
===========

TYPO3 now supports Amharic. Amharic is the working language of the federal
government of Ethiopia. It is written in the Ge'ez script (Ethiopic).

The ISO 639-1 code for Amharic is `am`, which is how TYPO3 accesses the
language internally.

Impact
======

A site language with an Amharic locale, such as `am_ET.UTF-8`, now uses the
labels of translation files with the `am` prefix, such as
`am.locallang.xlf`. Before, the frontend rendered all labels of such a
site language in English, unless the locale was registered in
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['localization']['locales']['user']`.

The backend interface can also be switched to Amharic. It shows English labels
until an Amharic translation exists on Crowdin. TYPO3 then fetches it like any
other language pack.

..  index:: Backend, Frontend, ext:core
