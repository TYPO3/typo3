<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace TYPO3\CMS\Extensionmanager\Controller;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\AllowedMethodsTrait;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Package\Exception;
use TYPO3\CMS\Core\Package\Exception\PackageStatesFileNotWritableException;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Package\PackageSetup;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Extbase\Http\ForwardResponse;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Exception\ExtensionManagerException;
use TYPO3\CMS\Extensionmanager\Service\ExtensionManagementService;
use TYPO3\CMS\Extensionmanager\Utility\InstallUtility;

/**
 * Controller for handling extension related actions like
 * installing, removing, downloading of data or files.
 *
 * @internal This class is a specific controller implementation and is not considered part of the Public TYPO3 API.
 */
class ActionController extends AbstractController
{
    use AllowedMethodsTrait;

    public function __construct(
        protected readonly InstallUtility $installUtility,
        protected readonly ExtensionManagementService $managementService,
        protected readonly Registry $registry,
        protected readonly PackageManager $packageManager,
        protected readonly PackageSetup $packageSetup,
        protected readonly ExtensionConfiguration $extensionConfiguration,
    ) {}

    /**
     * Check extension dependencies without changing the installation state.
     * Returns whether the extension is currently installed and whether there
     * are unresolved dependency errors for activation.
     */
    protected function checkExtensionDependenciesAction(string $extensionKey): ResponseInterface
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');

        try {
            $this->assertComposerMode();
            $installedExtensions = ExtensionManagementUtility::getLoadedExtensionListArray();
            $isInstalled = in_array($extensionKey, $installedExtensions);

            if (!$isInstalled) {
                $extension = Extension::createFromExtensionArray(
                    $this->installUtility->enrichExtensionWithDetails($extensionKey, false)
                );
                $this->managementService->getAndResolveDependencies($extension);
                $dependencyErrors = $this->managementService->getDependencyErrors();

                if (!empty($dependencyErrors)) {
                    return $this->jsonResponse(json_encode([
                        'installed' => false,
                        'hasDependencyErrors' => true,
                        'dependencies' => $dependencyErrors,
                        'skipDependencyUri' => $this->uriBuilder->reset()->setFormat('json')->uriFor(
                            'installExtensionWithoutSystemDependencyCheck',
                            ['extensionKey' => $extensionKey],
                            'Action'
                        ),
                    ], JSON_THROW_ON_ERROR));
                }
            }

            return $this->jsonResponse(json_encode([
                'installed' => $isInstalled,
                'hasDependencyErrors' => false,
            ], JSON_THROW_ON_ERROR));
        } catch (ExtensionManagerException $e) {
            return $this->jsonResponse(json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR));
        }
    }

    /**
     * Toggle extension installation state action
     */
    protected function toggleExtensionInstallationStateAction(string $extensionKey): ResponseInterface
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');

        try {
            $this->assertComposerMode();
            $installedExtensions = ExtensionManagementUtility::getLoadedExtensionListArray();
            if (in_array($extensionKey, $installedExtensions)) {
                $this->installUtility->uninstall($extensionKey);
            } else {
                $extension = Extension::createFromExtensionArray(
                    $this->installUtility->enrichExtensionWithDetails($extensionKey, false)
                );
                if ($this->managementService->installExtension($extension) === false) {
                    return $this->jsonResponse(json_encode([
                        'success' => false,
                        'dependencies' => $this->managementService->getDependencyErrors(),
                        'skipDependencyUri' => $this->uriBuilder->reset()->setFormat('json')->uriFor(
                            'installExtensionWithoutSystemDependencyCheck',
                            ['extensionKey' => $extensionKey],
                            'Action'
                        ),
                    ], JSON_THROW_ON_ERROR));
                }
            }
        } catch (ExtensionManagerException|PackageStatesFileNotWritableException $e) {
            return $this->jsonResponse(json_encode(['success' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR));
        }

        return $this->jsonResponse(json_encode(['success' => true], JSON_THROW_ON_ERROR));
    }

    /**
     * Install an extension and omit dependency checking
     */
    public function installExtensionWithoutSystemDependencyCheckAction(string $extensionKey): ResponseInterface
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');

        $this->managementService->setSkipDependencyCheck(true);
        return new ForwardResponse('toggleExtensionInstallationState')->withArguments(['extensionKey' => $extensionKey]);
    }

    /**
     * Remove an extension (if it is still installed, uninstall it first)
     */
    protected function removeExtensionAction(string $extension): ResponseInterface
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');

        try {
            if (Environment::isComposerMode()) {
                throw new ExtensionManagerException(
                    'The system is set to composer mode. You are not allowed to remove any extension.',
                    1590314046
                );
            }

            $this->installUtility->removeExtension($extension);
            $this->addFlashMessage(
                LocalizationUtility::translate(
                    'extensionList.remove.message',
                    'extensionmanager',
                    [
                        $extension,
                    ]
                ) ?? ''
            );
        } catch (ExtensionManagerException|Exception $e) {
            $this->addFlashMessage($e->getMessage(), '', ContextualFeedbackSeverity::ERROR);
        }

        return $this->htmlResponse('');
    }

    /**
     * Download an extension as a zip file
     */
    protected function downloadExtensionZipAction(string $extension): ResponseInterface
    {
        if (Environment::isComposerMode()) {
            throw new ExtensionManagerException(
                'The system is set to composer mode. You are not allowed to export extension archives.',
                1634662405
            );
        }

        $fileName = $this->createZipFileFromExtension($extension);
        $response = $this->responseFactory
            ->createResponse()
            ->withAddedHeader('Content-Type', 'application/zip')
            ->withAddedHeader('Content-Length', (string)(filesize($fileName) ?: ''))
            ->withAddedHeader('Content-Disposition', 'attachment; filename="' . basename($fileName) . '"')
            ->withBody($this->streamFactory->createStreamFromFile($fileName));

        unlink($fileName);

        return $response;
    }

    /**
     * Reloads the static SQL data of an extension
     */
    protected function reloadExtensionDataAction(string $extensionKey): ResponseInterface
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');

        $packages = [];
        $package = $this->packageManager->getPackage($extensionKey);
        $registryKey = $extensionKey . ':ext_tables_static+adt.sql';
        $this->registry->remove('extensionDataImport', $registryKey);
        $packages[$extensionKey] = $package;
        $this->packageSetup->setup($packages);

        return new Response();
    }

    /**
     * Create a zip file from an extension
     *
     * @return string Name and path of create zip file
     */
    protected function createZipFileFromExtension(string $extensionKey): string
    {
        $extensionDetails = $this->installUtility->enrichExtensionWithDetails($extensionKey);
        $extensionPath = $extensionDetails['packagePath'];

        // Add trailing slash to the extension path, getAllFilesAndFoldersInPath explicitly requires that.
        $extensionPath = PathUtility::sanitizeTrailingSeparator($extensionPath);

        $version = (string)$extensionDetails['version'];
        if (empty($version)) {
            $version = '0.0.0';
        }

        $temporaryPath = Environment::getVarPath() . '/transient/';
        if (!@is_dir($temporaryPath)) {
            GeneralUtility::mkdir($temporaryPath);
        }
        $fileName = $temporaryPath . $extensionKey . '_' . $version . '_' . date('YmdHi', $GLOBALS['EXEC_TIME']) . '.zip';

        $zip = new \ZipArchive();
        $zip->open($fileName, \ZipArchive::CREATE);

        $excludePattern = (string)$this->extensionConfiguration->get('extensionmanager', 'excludeForPackaging');

        // Get all the files of the extension, but exclude the ones specified in the excludePattern
        $files = GeneralUtility::getAllFilesAndFoldersInPath(
            [], // No files pre-added
            $extensionPath, // Start from here
            '', // Do not filter files by extension
            true, // Include subdirectories
            PHP_INT_MAX, // Recursion level
            $excludePattern        // Files and directories to exclude.
        );

        // Make paths relative to extension root directory.
        $files = GeneralUtility::removePrefixPathFromList($files, $extensionPath);
        $files = is_array($files) ? $files : [];

        // Remove the one empty path that is the extension dir itself.
        $files = array_filter($files);

        foreach ($files as $file) {
            $fullPath = $extensionPath . $file;
            // Distinguish between files and directories, as creation of the archive
            // fails on Windows when trying to add a directory with "addFile".
            if (is_dir($fullPath)) {
                $zip->addEmptyDir($file);
            } else {
                $zip->addFile($fullPath, $file);
            }
        }

        $zip->close();
        return $fileName;
    }

    protected function assertComposerMode(): void
    {
        if (Environment::isComposerMode()) {
            throw new ExtensionManagerException(
                'The system is set to composer mode. You are not allowed to activate or deactivate any extension.',
                1629922856
            );
        }
    }
}
