..  include:: /Includes.rst.txt

..  _feature-107926-1797062002:

===========================================
Feature: #107926 - Process HEIC/HEIF images
===========================================

See :issue:`107926`

Description
===========

HEIF (High Efficiency Image File Format) is an image container standardized
by MPEG. Many smartphones and cameras store photos in it, usually as HEIC
files, which hold HEVC-encoded images.

TYPO3 can now read and write HEIC and HEIF files when ImageMagick or
GraphicsMagick has been built with libheif and can write the format.
:shell:`convert -list format` must list :shell:`HEIC` and :shell:`HEIF` with
the mode :shell:`rw`.

HEIC/HEIF processing is opt-in: the file extensions are not part of the
default value of :php:`$GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext']`.

The quality of generated HEIC/HEIF files is configured with the new setting
:php:`$GLOBALS['TYPO3_CONF_VARS']['GFX']['heic_quality']`. It takes a value
between 1 (low quality, small file size) and 100 (best quality, large file
size). The default value is 85.

The :guilabel:`Environment > Image Processing` module of the Install Tool
reads and writes a HEIC test image, and the :guilabel:`Reports` module shows
whether HEIC/HEIF processing is enabled and supported by the system.

GIFBUILDER cannot create HEIC/HEIF images, as the GD library of PHP does not
support the format.

Impact
======

Once :php:`heic` and :php:`heif` are added to
:php:`$GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext']`, editors can use
HEIC/HEIF files as images, and integrators can request HEIC/HEIF as the
target format of processed images.

By default, processed images of HEIC/HEIF files are still written as PNG, as
configured in :php:`$GLOBALS['TYPO3_CONF_VARS']['GFX']['imageFileConversionFormats']`.
Most browsers cannot display HEIC/HEIF files, so a web format such as WebP is
the better target for the frontend:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'] .= ',heic,heif';
    $GLOBALS['TYPO3_CONF_VARS']['GFX']['imageFileConversionFormats']['heic'] = 'webp';
    $GLOBALS['TYPO3_CONF_VARS']['GFX']['imageFileConversionFormats']['heif'] = 'webp';

..  index:: FAL, LocalConfiguration, ext:core
