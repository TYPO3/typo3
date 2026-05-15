..  include:: /Includes.rst.txt


..  _prototypes.prototypeIdentifier.formengine:

============
[formEngine]
============


..  _prototypes.prototypeIdentifier.formengine-properties:

Properties
==========

..  _prototypes.prototypeIdentifier.formengine.translationfiles:

translationFiles
----------------

..  deprecated:: 15.0
    Use translation references like
    ``my_extension.messages:key`` or
    ``LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:key``
    as option values instead. The option will stop working in TYPO3 v16.

:aspect:`Option path`
    prototypes.<prototypeIdentifier>.formEngine.translationFiles

:aspect:`Data type`
    string/ array

:aspect:`Needed by`
    Backend (plugin)

:aspect:`Mandatory`
    No

:aspect:`Default value (for prototype 'standard')`
    undefined

:aspect:`Good to know`
    -   :ref:`"Translate form plugin settings"<concepts-formplugin-translation-formengine>`

:aspect:`Description`
    Filesystem path(s) to translation files which should be searched for form plugin translations.
