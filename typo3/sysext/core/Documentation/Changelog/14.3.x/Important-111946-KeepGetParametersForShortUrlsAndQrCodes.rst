..  include:: /Includes.rst.txt

..  _important-111946-1797972274:

====================================================================
Important: #111946 - Keep GET parameters for short URLs and QR codes
====================================================================

See :issue:`111946`

Description
===========

The forms for short URLs and QR codes now contain the field
"Keep GET Parameters", which is enabled for new records.

Editors without permission for this field get it enabled as well. Before,
their new short URLs and QR codes dropped the query string and were not
protected against :bash:`redirects:cleanup`.

Existing records are not changed. Short URLs and QR codes created by such
editors have to be updated manually by a user with access to the fields
"Keep GET Parameters" and "Protected".

..  index:: Backend, TCA, ext:redirects
