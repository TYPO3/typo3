..  include:: /Includes.rst.txt

..  _feature-111712-1796979067:

======================================================================
Feature: #111712 - Show definition sources in Active TypoScript module
======================================================================

See :issue:`111712`

Description
===========

The :guilabel:`Active TypoScript` module now shows where a
constant or setup property has been defined. Each source is listed with the
name of the include and the line number, in the order of evaluation. The last
entry is the one that defines the final value.

The sources are available as a tooltip on the properties in the tree and as
a list in the detail view of a property.

Impact
======

Integrators can see directly which TypoScript file and line contributes to a
property, without searching through all included files.

The sources are only collected by the comment aware AST builder used by the
backend module. The AST builder used for the frontend rendering is not
affected.

The PHP interface :php:`\TYPO3\CMS\Core\TypoScript\AST\Node\NodeInterface`
has been extended by the methods :php:`addSource()` and :php:`getSources()`.
Custom implementations of the interface need to add both methods. Classes
extending :php:`\TYPO3\CMS\Core\TypoScript\AST\Node\AbstractNode` are not
affected.

..  index:: Backend, PHP-API, TypoScript, ext:core, ext:tstemplate
