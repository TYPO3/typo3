..  include:: /Includes.rst.txt

..  _feature-62091-1797418060:

==================================================================
Feature: #62091 - Handle name conflicts when creating files in FAL
==================================================================

See :issue:`62091`

Description
===========

The method :php:`createFile()` of :php:`\TYPO3\CMS\Core\Resource\Folder` and
:php:`\TYPO3\CMS\Core\Resource\ResourceStorage` accepts a
:php:`\TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior` as new last argument
:php:`$conflictMode`. It defines what happens if a file with the same name
exists already:

*   :php:`DuplicationBehavior::CANCEL` throws an exception (default)
*   :php:`DuplicationBehavior::RENAME` creates the file with a unique name
*   :php:`DuplicationBehavior::REPLACE` empties and returns the existing file

Impact
======

Extensions can create files without checking for existing files first:

..  code-block:: php

    $folder->createFile('file.txt', DuplicationBehavior::RENAME)
        ->setContents($content);

..  index:: FAL, PHP-API, ext:core
