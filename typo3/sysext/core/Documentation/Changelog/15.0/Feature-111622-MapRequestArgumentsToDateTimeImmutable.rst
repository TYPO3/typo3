..  include:: /Includes.rst.txt

..  _feature-111622-1795701815:

=====================================================================
Feature: #111622 - Map request arguments to DateTimeImmutable objects
=====================================================================

See :issue:`111622`

Description
===========

Extbase's property mapper can now convert request arguments and submitted
properties to :php:`\DateTimeImmutable` in addition to :php:`\DateTime`. The
same :php:`\TYPO3\CMS\Extbase\Property\TypeConverter\DateTimeConverter` handles
both target types. Supported sources (string, integer and array), the
:php:`DateTimeConverter::CONFIGURATION_DATE_FORMAT` option, the array keys
such as :php:`timezone`, :php:`hour`, :php:`minute` and :php:`second` and the
error messages are identical for both.

Subclasses of :php:`\DateTime` and :php:`\DateTimeImmutable` are converted to
an instance of the requested class.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Controller/EventController.php

    public function showAction(\DateTimeImmutable $date): ResponseInterface
    {
        // $date is created from the request argument "date",
        // for example "2025-12-24T18:00:00+00:00"
    }

..  code-block:: php
    :caption: EXT:my_extension/Classes/Domain/Model/Event.php

    protected ?\DateTimeImmutable $start = null;

    public function setStart(\DateTimeImmutable $start): void
    {
        $this->start = $start;
    }

Impact
======

Action arguments and model properties can be typed as
:php:`\DateTimeImmutable`. Immutable dates are recommended: a change of a
:php:`\DateTime` object in place is not noticed when values are compared by
identity, for example by doctrine/orm, whereas a replaced
:php:`\DateTimeImmutable` is detected by any comparison.

Existing code using :php:`\DateTime` keeps working unchanged.

..  index:: PHP-API, ext:extbase
