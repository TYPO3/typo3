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

namespace TYPO3\CMS\Backend\Tests\Functional\Backend\ToolbarItems;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Backend\ToolbarItems\ClearCacheToolbarItem;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ClearCacheToolbarItemTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ClearCacheToolbarItemUsers.csv');
    }

    #[Test]
    public function cacheActionsOfAdminAreNotOfferedToEditorServedLater(): void
    {
        $this->setUpBackendUser(1);
        $subject = $this->get(ClearCacheToolbarItem::class);
        self::assertTrue($subject->checkAccess());
        self::assertTrue($subject->hasDropDown());

        $this->setUpBackendUser(2);
        $subject = $this->get(ClearCacheToolbarItem::class);
        self::assertTrue($subject->checkAccess());
        self::assertFalse($subject->hasDropDown());
    }

    #[Test]
    public function cacheActionsOfEditorDoNotLimitAdminServedLater(): void
    {
        $this->setUpBackendUser(2);
        $subject = $this->get(ClearCacheToolbarItem::class);
        self::assertTrue($subject->checkAccess());
        self::assertFalse($subject->hasDropDown());

        $this->setUpBackendUser(1);
        $subject = $this->get(ClearCacheToolbarItem::class);
        self::assertTrue($subject->checkAccess());
        self::assertTrue($subject->hasDropDown());
    }

    #[Test]
    public function editorWithoutCacheOptionsHasNoAccessAfterAdmin(): void
    {
        $this->setUpBackendUser(1);
        self::assertTrue($this->get(ClearCacheToolbarItem::class)->checkAccess());

        $this->setUpBackendUser(3);
        self::assertFalse($this->get(ClearCacheToolbarItem::class)->checkAccess());
    }
}
