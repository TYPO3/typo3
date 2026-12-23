..  include:: /Includes.rst.txt

..  _important-106462-1798016782:

=========================================================================
Important: #106462 - Extbase validation error hides controller and action
=========================================================================

See :issue:`106462`

Description
===========

If the validation of action arguments failed, the default error flash message
named the controller class and the action method. The same applied to the
response with status 400 that is sent if the request has no referrer to go back
to. Both texts were shown to website visitors.

Both places now show the label :code:`validation.action.defaultmessage` from
:file:`EXT:extbase/Resources/Private/Language/locallang.xlf`:

..  code-block:: text

    The submitted data is invalid. Please check your input and try again.

The label can be translated and overridden like any other label.

Controllers that override :php:`getErrorFlashMessage()` to return their own
message, or :php:`false` to suppress it, work as before.

Tests or other code that compare the old text have to be adjusted. Developers
who used the text to find the failing controller and action no longer find these
there.

..  index:: PHP-API, ext:extbase
