.. include:: /Includes.rst.txt

.. _feature-111177-1752019200:

============================================
Feature: #111177 - New TCA type "coordinate"
============================================

See :issue:`111177`

Description
===========

A new TCA field type called `coordinate` has been added to TYPO3 Core. It stores
a latitude/longitude pair and exposes it as an immutable value object. It gives
integrators a simple way to add a geo coordinate field with a single TCA type
declaration.

The value is persisted as a small JSON payload with the short keys `lat` and
`lng` in a single column, for example `{"lat":47.0707,"lng":15.4395}`. An empty
field is stored as `NULL`. An invalid or out-of-range value is not saved, the
stored one is kept. In FlexForms the value is stored as the same JSON string, an
empty field as empty string.

TCA Configuration
-----------------

..  code-block:: php
    :caption: Configuration/TCA/tx_myextension_mymodel.php

    'location' => [
        'label' => 'Location',
        'config' => [
            'type' => 'coordinate',
        ],
    ],

The FormEngine element renders two number inputs for latitude and longitude.
Both are rounded to 6 decimal digits, a precision of about 11 centimeters. The
option `scale` changes the number of decimal digits, from 0 to 10:

..  code-block:: php
    :caption: Configuration/TCA/tx_myextension_mymodel.php

    'config' => [
        'type' => 'coordinate',
        'scale' => 4,
    ],

The option `default` sets the value of new records, given in the stored JSON
format or as `"<latitude>,<longitude>"` string. With the option `required`, an
empty value is not saved:

..  code-block:: php
    :caption: Configuration/TCA/tx_myextension_mymodel.php

    'config' => [
        'type' => 'coordinate',
        'default' => '{"lat":48.2082,"lng":16.3738}',
        'required' => true,
    ],

Value object
------------

When accessing the field through the Record API or Extbase, the value is a
:php:`\TYPO3\CMS\Core\Coordinate\Coordinate` object with the public readonly
properties `latitude` and `longitude`. It is castable to a string
(`"<lat>,<lng>"`) and JSON-serializable (`{"lat":…,"lng":…}`). The Record API
returns this object for fields in FlexForms as well. An empty field is `null`.

..  code-block:: php

    // Record API
    $latitude = $record->get('location')?->latitude;

    // Extbase domain model
    protected ?\TYPO3\CMS\Core\Coordinate\Coordinate $location = null;

Impact
======

Integrators can add a latitude/longitude field with `'type' => 'coordinate'`.
The value is available as a `Coordinate` value object in the Record API and
Extbase.

..  index:: Backend, JavaScript, PHP-API, TCA, ext:core
