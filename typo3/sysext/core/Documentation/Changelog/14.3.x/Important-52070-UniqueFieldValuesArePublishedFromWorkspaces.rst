..  include:: /Includes.rst.txt

..  _important-52070-1796938956:

======================================================================
Important: #52070 - Unique field values are published from workspaces
======================================================================

See :issue:`52070`

Description
===========

Fields of :php:`type` :php:`input` and :php:`email` with the :php:`eval`
keywords :php:`unique` or :php:`uniqueInPid` kept their live value when a
workspace version was published. A change of such a field in a workspace was
silently dropped.

These values are now published like any other field. Publishing checks them
again against the live records. A value that another record uses by now gets
a number appended, the same way saving a record does.

Moving a record now checks :php:`uniqueInPid` values against the target page
and :php:`uniqueInSite` slugs against the target site, instead of the source,
in live and in workspaces.

Workspace versions that exist already publish their values as well. A version
can hold a value with a number appended, for example "alias0", if it was saved
while a version of the same record existed in another workspace. Check such
versions before publishing them.

Slug fields are not affected by this change.

..  index:: Backend, TCA, ext:core, ext:workspaces
