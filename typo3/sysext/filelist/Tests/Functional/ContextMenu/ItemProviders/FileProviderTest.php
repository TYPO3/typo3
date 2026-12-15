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

namespace TYPO3\CMS\Filelist\Tests\Functional\ContextMenu\ItemProviders;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\ContextMenu\ContextMenu;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filelist'];

    /**
     * @var array<string, non-empty-string>
     */
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/filelist/Tests/Functional/Fixtures/ContextMenu/keep.txt' => 'fileadmin/user_upload/foo/keep.txt',
    ];

    #[Test]
    public function fileMountRootOffersContextMenu(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ContextMenu/FileMountEditor.csv');
        $backendUser = $this->setUpBackendUser(5);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $items = $this->get(ContextMenu::class)->getItems('sys_filemount', '1:/user_upload/foo/');

        self::assertArrayHasKey('info', $items);
        self::assertArrayHasKey('new', $items);
    }
}
