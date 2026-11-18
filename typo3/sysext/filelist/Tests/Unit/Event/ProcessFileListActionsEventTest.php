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

namespace TYPO3\CMS\Filelist\Tests\Unit\Event;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\ActionGroup;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Backend\Template\Components\ComponentGroup;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Filelist\Event\ProcessFileListActionsEvent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ProcessFileListActionsEventTest extends UnitTestCase
{
    #[Test]
    public function removeActionRemovesEmptyAction(): void
    {
        $view = new GenericButton();
        $primary = new ComponentGroup('primary');
        $primary->add('view', $view);
        $primary->add('metadata', null);
        $event = new ProcessFileListActionsEvent(
            $primary,
            new ComponentGroup('secondary'),
            new File(['identifier' => '/foo.jpg', 'name' => 'foo.jpg'], self::createStub(ResourceStorage::class)),
            new ServerRequest(),
        );

        $event->removeAction('metadata');

        self::assertFalse($event->hasAction('metadata'));
        self::assertSame(['view' => $view], $event->getActionGroup(ActionGroup::primary)->getItems(new GenericButton()));
    }

    #[Test]
    public function moveActionToMovesEmptyAction(): void
    {
        $primary = new ComponentGroup('primary');
        $primary->add('view', new GenericButton());
        $primary->add('metadata', null);
        $event = new ProcessFileListActionsEvent(
            $primary,
            new ComponentGroup('secondary'),
            new File(['identifier' => '/foo.jpg', 'name' => 'foo.jpg'], self::createStub(ResourceStorage::class)),
            new ServerRequest(),
        );

        $event->moveActionTo('metadata', ActionGroup::secondary);

        self::assertFalse($event->hasAction('metadata', ActionGroup::primary));
        self::assertTrue($event->hasAction('metadata', ActionGroup::secondary));
    }
}
