..  include:: /Includes.rst.txt

..  _important-111466-1794837981:

=========================================================
Important: #111466 - Flag icons optimized for small sizes
=========================================================

See :issue:`111466`

Description
===========

The flag icons shipped with TYPO3 are now based on the "flagpack" icon set,
which is drawn specifically for small sizes. Previously, the flags were
rendered from a detailed flag set whose coats of arms and fine structures
were lost at the 16 pixel size used in the backend.

All flags share rounded corners and a subtle outline. The TYPO3-specific
flags, like the colored flags, :samp:`flags-multiple` and
:samp:`flags-en-us-gb`, have been redrawn in the same style.

The flags are still delivered as WebP images in
:file:`EXT:core/Resources/Public/Icons/Flags/`, now with a resolution of
64 pixels, so they stay sharp on high resolution screens. All existing
icon identifiers (:samp:`flags-<code>`) and file names are kept.

New flags are :samp:`flags-gb-ukm` (United Kingdom) as well as
:samp:`flags-bq-bo`, :samp:`flags-bq-sa` and :samp:`flags-bq-se` (Bonaire,
Saba, Sint Eustatius). They can be selected as flag of a site language.

..  index:: Backend, ext:core
