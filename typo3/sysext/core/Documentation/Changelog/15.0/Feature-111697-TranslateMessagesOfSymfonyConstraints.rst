..  include:: /Includes.rst.txt

..  _feature-111697-1796100000:

============================================================
Feature: #111697 - Translate messages of Symfony constraints
============================================================

See :issue:`111697`

Description
===========

Messages of Symfony constraints used on Extbase model properties, for example
:php:`#[Length(max: 80)]`, are now translated into the language of the current
request. Previously, they were always English.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Domain/Model/Product.php

    use Symfony\Component\Validator\Constraints\Length;

    class Product extends AbstractEntity
    {
        #[Length(max: 80)]
        protected string $title = '';
    }

With German as the current language, the validation error reads
"Diese Zeichenkette ist zu lang. Sie sollte höchstens 80 Zeichen haben."
instead of "This value is too long. It should have 80 characters or less."

The translations are taken from the catalogs shipped with
:composer:`symfony/validator`, which cover more than 50 languages. No
language pack needs to be installed for them.

The catalogs are loaded directly with the translation component of Symfony,
not with the localization of TYPO3. Therefore, label overrides via
:php:`$GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']`, language
packs and the fallback chains of TYPO3 locales do not apply to them.

To change or translate such a message with the means of TYPO3, pass a label
reference as message of the constraint, for example
:php:`#[Length(max: 80, maxMessage: 'my_extension.messages:title.tooLong')]`.
The label is then translated with the localization of TYPO3.

The following rules apply:

*   The language is taken from the current request: in the frontend the
    language of the site language, otherwise the language of the backend user.
    Without a request and without a backend user, English is used.
*   A locale with a region that has no catalog of its own uses the catalog of
    its language, for example :php:`de_AT` uses :php:`de`.
*   A locale without a Symfony catalog results in English.
*   A message that is a label reference takes precedence and is translated
    with the TYPO3 labels as before.
*   A custom message that is not a label reference is not translated. If it
    matches an English Symfony source message literally, it is translated
    nevertheless.

Impact
======

Validation errors of Symfony constraints are shown in the language of the
current request without further configuration. Code or tests that compare
these messages with the English text need to be adjusted when the request
language is not English.

Extbase validators and Symfony constraints are translated from different
sources: Extbase validators use the labels of TYPO3 and need the language pack,
Symfony constraints use the catalogs of :composer:`symfony/validator`. Without
an installed language pack, a form may therefore show German messages for
Symfony constraints next to English messages for Extbase validators.
Conversely, a language without a Symfony catalog stays English for Symfony
constraints, even if a TYPO3 language pack covers it.

..  index:: PHP-API, ext:extbase
