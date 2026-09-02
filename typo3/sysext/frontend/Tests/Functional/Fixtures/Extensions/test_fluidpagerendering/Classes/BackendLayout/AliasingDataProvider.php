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

namespace TYPO3Tests\TestFluidPageRendering\BackendLayout;

use TYPO3\CMS\Backend\View\BackendLayout\BackendLayout;
use TYPO3\CMS\Backend\View\BackendLayout\BackendLayoutCollection;
use TYPO3\CMS\Backend\View\BackendLayout\DataProviderContext;
use TYPO3\CMS\Backend\View\BackendLayout\DataProviderInterface;

/**
 * Resolves the layout "requested" to a layout carrying the identifier
 * "resolved", to verify that consumers use the identifier of the resolved
 * page layout instead of resolving the identifier a second time themselves.
 */
final class AliasingDataProvider implements DataProviderInterface
{
    private const string CONFIGURATION = 'backend_layout {
  colCount = 1
  rowCount = 1
  rows {
    1 {
      columns {
        1 {
          name = Main
          colPos = 0
          identifier = main
        }
      }
    }
  }
}';

    public function addBackendLayouts(DataProviderContext $dataProviderContext, BackendLayoutCollection $backendLayoutCollection): void
    {
        $backendLayoutCollection->add($this->createBackendLayout());
    }

    public function getBackendLayout($identifier, $pageId): ?BackendLayout
    {
        if ($identifier !== 'requested') {
            return null;
        }
        return $this->createBackendLayout();
    }

    public function getIdentifier(): string
    {
        return 'testalias';
    }

    private function createBackendLayout(): BackendLayout
    {
        return BackendLayout::create('resolved', 'Resolved layout', self::CONFIGURATION);
    }
}
