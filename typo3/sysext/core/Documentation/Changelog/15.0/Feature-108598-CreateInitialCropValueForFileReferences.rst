..  include:: /Includes.rst.txt

..  _feature-108598-1796810413:

===================================================================
Feature: #108598 - Create the initial crop value of file references
===================================================================

See :issue:`108598`

Description
===========

A file reference that is created in the backend gets its :sql:`crop` value
from the crop configuration of the field it is attached to: every crop
variant is restricted to its selected aspect ratio and centered in the
image. Until now, this value was only calculated by FormEngine. File
references created by importers, Extbase or the DataHandler were rendered
uncropped where a crop variant restricts the aspect ratio or sets a crop
area.

The new service
:php:`\TYPO3\CMS\Core\Imaging\ImageManipulation\FileReferenceCropResolver`
calculates this value without the backend. It respects the
:php:`cropVariants` configuration of :sql:`sys_file_reference.crop`, the
:php:`overrideChildTca` configuration of the parent field, the
:php:`columnsOverrides` configuration of the parent record type and the
:php:`columnsOverrides` configuration of the file type, in the same order as
FormEngine does.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Import/ImageImporter.php

    use TYPO3\CMS\Core\Imaging\ImageManipulation\FileReferenceCropResolver;
    use TYPO3\CMS\Core\Resource\File;

    public function __construct(
        private readonly FileReferenceCropResolver $fileReferenceCropResolver,
    ) {}

    public function createReferenceData(File $file, int $contentElementUid): array
    {
        return [
            'uid_local' => $file->getUid(),
            'uid_foreign' => $contentElementUid,
            'tablenames' => 'tt_content',
            'fieldname' => 'image',
            'crop' => $this->fileReferenceCropResolver->createInitialCropValue(
                $file,
                'tt_content',
                'image',
                'textpic',
            ),
        ];
    }

The last argument is the record type of the parent record. It can be
omitted for tables without record types. A field that is not of type
:php:`file` throws an :php:`\InvalidArgumentException`.

The :sql:`crop` value is empty wherever FormEngine stores none either: for
files without dimensions, for file types that do not show the crop field
(for example PDF documents with the default configuration), for file
extensions that the :php:`allowedExtensions` option of the crop field does
not allow, and for a crop field that is :php:`readOnly`.

The method :php:`resolveCropVariants()` returns the crop variants
configuration that is used to create the value. The image manipulation
element in FormEngine normalizes its crop variants the same way, so the
default crop variant and its options are defined in one place.

Crop variants configured via page TSconfig :typoscript:`TCEFORM` depend on
the page of the record and are not taken into account.

Impact
======

File references created outside of FormEngine can get the same
:sql:`crop` value as file references created in the backend, without
building the JSON structure by hand.

..  index:: FAL, PHP-API, TCA, ext:core
