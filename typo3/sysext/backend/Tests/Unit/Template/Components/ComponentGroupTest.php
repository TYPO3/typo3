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

namespace TYPO3\CMS\Backend\Tests\Unit\Template\Components;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Backend\Template\Components\ComponentGroup;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ComponentGroupTest extends UnitTestCase
{
    #[Test]
    public function removeRemovesItem(): void
    {
        $subject = new ComponentGroup('primary');
        $subject->add('edit', new GenericButton());
        $subject->remove('edit');
        self::assertFalse($subject->has('edit'));
    }

    #[Test]
    public function removeRemovesEmptyItem(): void
    {
        $subject = new ComponentGroup('primary');
        $subject->add('moveUp', null);
        self::assertTrue($subject->has('moveUp'));
        $subject->remove('moveUp');
        self::assertFalse($subject->has('moveUp'));
    }

    #[Test]
    public function getItemsDoesNotReturnPlaceholderForRemovedEmptyItem(): void
    {
        $edit = new GenericButton();
        $placeholder = new GenericButton();
        $subject = new ComponentGroup('primary');
        $subject->add('edit', $edit);
        $subject->add('moveUp', null);
        $subject->add('delete', null);
        $subject->remove('moveUp');
        self::assertSame(['edit' => $edit, 'delete' => $placeholder], $subject->getItems($placeholder));
    }
}
