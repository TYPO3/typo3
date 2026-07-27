..  include:: /Includes.rst.txt

..  _breaking-110301-1785110401:

==========================================================================
Breaking: #110301 - Extension Manager asks TER instead of an imported list
==========================================================================

See :issue:`110301`

Description
===========

With :issue:`109582`, the "Get Extensions" module browses the TYPO3
Extension Repository (TER) through its REST API. Every other question the
Extension Manager has about TER is now answered by TER directly as well:
the package to download is resolved from the FAIR metadata document of the
extension (see :issue:`109312`) and, whenever that document can not answer,
from the REST API, which also answers the versions fulfilling a dependency
and the updates available for an installed extension.

The local mirror of the TER extension list is therefore not needed anymore.
The file :file:`extensions.xml.gz` is no longer downloaded, and the
database table :sql:`tx_extensionmanager_domain_model_extension` it was
imported into is gone. Along with it, the following has been removed:

-   The interface
    :php:`\TYPO3\CMS\Extensionmanager\Remote\ListableRemoteInterface` and
    the method
    :php:`\TYPO3\CMS\Extensionmanager\Remote\RemoteRegistry->getListableRemotes()`.
    A remote registered with the :yaml:`extension.remote` tag only needs to
    implement
    :php:`\TYPO3\CMS\Extensionmanager\Remote\ExtensionDownloaderRemoteInterface`.

-   The classes
    :php:`\TYPO3\CMS\Extensionmanager\Domain\Repository\BulkExtensionRepositoryWriter`
    and :php:`\TYPO3\CMS\Extensionmanager\Parser\ExtensionXmlParser`, which
    imported the extension list into the database.

-   The "Update now" button in the "Get Extensions" module, together with
    :php:`\TYPO3\CMS\Extensionmanager\Controller\UpdateFromTerController`.

-   The scheduler task "Update extension list"
    (:php:`\TYPO3\CMS\Extensionmanager\Task\UpdateExtensionListTask`).

-   The status "Update status of typo3.org main repository extension list"
    in the reports module.

-   The option to empty the table in the "Clear tables" view of the install
    tool.

Answers of TER are cached for an hour in the
"extensionmanager_ter_api" cache, including the answer that an
extension is unknown to TER. System extensions are not looked up in TER at
all.

Impact
======

The database analyzer in the install tool offers to drop the table
:sql:`tx_extensionmanager_domain_model_extension`. In installations that
regularly updated the extension list, this commonly frees more than 100 MB.

Remotes implementing
:php-short:`\TYPO3\CMS\Extensionmanager\Remote\ListableRemoteInterface` cause
a fatal PHP error. Calling
:php-short:`\TYPO3\CMS\Extensionmanager\Remote\RemoteRegistry->getListableRemotes()`
causes a fatal PHP error as well.

Existing scheduler tasks "Update extension list" can not be executed
anymore, the scheduler module reports them as not registered.

When TER can not be reached, the "Get Extensions" and "Distributions" views
show an error message instead of the list, extensions can not be installed
from TER, and the list of installed extensions is shown without update and
security information from TER. With :php:`offlineMode` enabled in the
extension configuration of the Extension Manager, TER is not asked at all.

Affected installations
======================

Installations with a custom extension remote implementing
:php-short:`\TYPO3\CMS\Extensionmanager\Remote\ListableRemoteInterface`, or
using one of the removed classes - which apart from the interface were all
marked as :php:`@internal`. The extension scanner reports such usages.

Installations with a scheduler task "Update extension list" are affected
as well.

Migration
=========

Drop the table :sql:`tx_extensionmanager_domain_model_extension` with the
database analyzer of the install tool, and delete the scheduler tasks
"Update extension list".

Remove :php-short:`\TYPO3\CMS\Extensionmanager\Remote\ListableRemoteInterface`
and its methods :php:`getAvailablePackages()`, :php:`needsUpdate()` and
:php:`getLastUpdate()` from custom remotes. Such a remote can still
download extensions, which extensions it offers can not be browsed in the
Extension Manager anymore.

..  index:: Backend, Database, PHP-API, FullyScanned, ext:extensionmanager, ext:install
