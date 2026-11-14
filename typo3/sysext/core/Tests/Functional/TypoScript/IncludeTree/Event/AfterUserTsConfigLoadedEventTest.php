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

namespace TYPO3\CMS\Core\Tests\Functional\TypoScript\IncludeTree\Event;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Event\AfterUserTsConfigLoadedEvent;
use TYPO3\CMS\Core\TypoScript\UserTsConfigFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AfterUserTsConfigLoadedEventTest extends FunctionalTestCase
{
    #[Test]
    public function tsConfigAddedByEventIsEvaluatedAfterUserGroupTsConfig(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/userTsConfigTestFixture.csv');
        $backendUser = $this->setUpBackendUser(4);
        $this->addListener(static function (AfterUserTsConfigLoadedEvent $event): void {
            $event->addTsConfig('loadedFromUserGroup := addToList(addedByEvent)');
        });

        $userTsConfig = $this->get(UserTsConfigFactory::class)->create($backendUser);

        self::assertSame('loadedFromUserGroupOverride,addedByEvent', $userTsConfig->getUserTsConfigArray()['loadedFromUserGroup']);
    }

    #[Test]
    public function tsConfigAddedByEventIsEvaluatedAfterUserTsConfig(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/userTsConfigTestFixture.csv');
        $backendUser = $this->setUpBackendUser(2);
        $this->addListener(static function (AfterUserTsConfigLoadedEvent $event): void {
            $event->addTsConfig('loadedFromUser = overriddenByEvent');
        });

        $userTsConfig = $this->get(UserTsConfigFactory::class)->create($backendUser);

        self::assertSame('overriddenByEvent', $userTsConfig->getUserTsConfigArray()['loadedFromUser']);
    }

    #[Test]
    public function eventProvidesCollectedTsConfigWhichCanBeReplaced(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/userTsConfigTestFixture.csv');
        $backendUser = $this->setUpBackendUser(4);
        $collectedTsConfig = [];
        $this->addListener(static function (AfterUserTsConfigLoadedEvent $event) use (&$collectedTsConfig): void {
            $collectedTsConfig = $event->getTsConfig();
            $event->setTsConfig(array_filter(
                $collectedTsConfig,
                static fn(string $tsConfig): bool => !str_contains($tsConfig, 'loadedFromUserGroupOverride')
            ));
        });

        $userTsConfig = $this->get(UserTsConfigFactory::class)->create($backendUser);

        self::assertContains('loadedFromUserGroup = loadedFromUserGroup', $collectedTsConfig);
        self::assertContains('loadedFromUserGroup = loadedFromUserGroupOverride', $collectedTsConfig);
        self::assertSame('loadedFromUserGroup', $userTsConfig->getUserTsConfigArray()['loadedFromUserGroup']);
    }

    private function addListener(\Closure $listener): void
    {
        $identifier = 'after-user-tsconfig-loaded-event-test';
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set($identifier, $listener);
        $this->get(ListenerProvider::class)->addListener(AfterUserTsConfigLoadedEvent::class, $identifier);
    }
}
