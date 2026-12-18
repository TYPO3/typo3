..  include:: /Includes.rst.txt

..  _feature-95559-1797536694:

===================================================================
Feature: #95559 - Configure the threshold for failed login warnings
===================================================================

See :issue:`95559`

Description
===========

When :php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr']` is set,
TYPO3 sends a warning email to that address once too many backend login
attempts have failed. Until now, the email was sent after more than three
failed attempts within one hour, and these values could not be changed.

Two new settings make this configurable:

:php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['warning_period']`
    The time span within which failed backend login attempts are counted, in
    a PHP relative format such as :php:`'15 minutes'` or :php:`'1 day'`, like
    :php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['loginRateLimitInterval']`. The
    default is :php:`'1 hour'`, an invalid value falls back to it. An empty
    string removes the time limit: all failed attempts since the last warning
    email are counted, regardless of their age.

:php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['warning_max_attempts']`
    The number of failed backend login attempts within the time span that is
    accepted before a warning email is sent. The default is :php:`3`, so the
    email is sent with the fourth failed attempt. :php:`0` sends a warning
    email on every failed attempt.

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr'] = 'security@example.com';
    // Warn after more than 10 failed attempts within 15 minutes
    $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_period'] = '15 minutes';
    $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_max_attempts'] = 10;

Impact
======

Integrators can adjust when warning emails about failed backend logins are
sent to the needs of an installation. Installations that do not set the new
options keep the previous behaviour.

..  index:: Backend, LocalConfiguration, ext:backend
