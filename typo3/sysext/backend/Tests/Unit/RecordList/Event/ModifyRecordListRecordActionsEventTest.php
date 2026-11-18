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

namespace TYPO3\CMS\Backend\Tests\Unit\RecordList\Event;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\RecordList\DatabaseRecordList;
use TYPO3\CMS\Backend\RecordList\Event\ModifyRecordListRecordActionsEvent;
use TYPO3\CMS\Backend\Template\Components\ActionGroup;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Backend\Template\Components\ComponentGroup;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ModifyRecordListRecordActionsEventTest extends UnitTestCase
{
    #[Test]
    public function removeActionRemovesEmptyAction(): void
    {
        $edit = new GenericButton();
        $primary = new ComponentGroup('primary');
        $primary->add('edit', $edit);
        $primary->add('moveUp', null);
        $primary->add('moveDown', new GenericButton());
        $event = new ModifyRecordListRecordActionsEvent(
            $primary,
            new ComponentGroup('secondary'),
            new RawRecord(1, 1, [], new ComputedProperties(), 'tt_content'),
            self::createStub(DatabaseRecordList::class),
            new ServerRequest(),
        );

        $event->removeAction('moveUp');
        $event->removeAction('moveDown');

        self::assertFalse($event->hasAction('moveUp'));
        self::assertFalse($event->hasAction('moveDown'));
        self::assertSame(['edit' => $edit], $event->getActionGroup(ActionGroup::primary)->getItems(new GenericButton()));
    }

    #[Test]
    public function moveActionToMovesEmptyAction(): void
    {
        $primary = new ComponentGroup('primary');
        $primary->add('edit', new GenericButton());
        $primary->add('delete', null);
        $event = new ModifyRecordListRecordActionsEvent(
            $primary,
            new ComponentGroup('secondary'),
            new RawRecord(1, 1, [], new ComputedProperties(), 'tt_content'),
            self::createStub(DatabaseRecordList::class),
            new ServerRequest(),
        );

        $event->moveActionTo('delete', ActionGroup::secondary);

        self::assertFalse($event->hasAction('delete', ActionGroup::primary));
        self::assertTrue($event->hasAction('delete', ActionGroup::secondary));
    }
}
