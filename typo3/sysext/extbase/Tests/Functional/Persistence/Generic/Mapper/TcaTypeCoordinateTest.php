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

namespace TYPO3\CMS\Extbase\Tests\Functional\Persistence\Generic\Mapper;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Person;

final class TcaTypeCoordinateTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['BE_USER'] = new BackendUserAuthentication();

        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
    }

    #[Test]
    public function tcaTypeCoordinateCanBeHandled(): void
    {
        $coordinate = new Coordinate(47.0707, 15.4395);

        $entity = new Person();
        $entity->setCoordinate($coordinate);
        self::assertInstanceOf(Coordinate::class, $entity->getCoordinate());

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($entity);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($entity);
        $persistenceManager->clearState();

        $reloaded = $persistenceManager->getObjectByIdentifier($uid, Person::class);

        self::assertInstanceOf(Coordinate::class, $reloaded->getCoordinate());
        self::assertSame(47.0707, $reloaded->getCoordinate()->latitude);
        self::assertSame(15.4395, $reloaded->getCoordinate()->longitude);
    }

    #[Test]
    public function tcaTypeCoordinateIsStoredAsSingleEncodedJson(): void
    {
        $entity = new Person();
        $entity->setCoordinate(new Coordinate(47.0707, 15.4395));

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($entity);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($entity);
        $persistenceManager->clearState();

        $rawValue = $this->getConnectionPool()
            ->getConnectionForTable('tx_blogexample_domain_model_person')
            ->select(['coordinate'], 'tx_blogexample_domain_model_person', ['uid' => $uid])
            ->fetchOne();

        // Stored exactly once, not double-encoded ('"{\"lat\":...}"'). The raw value is
        // decoded, as some DBMS like MySQL normalize the whitespace of JSON columns.
        self::assertSame(['lat' => 47.0707, 'lng' => 15.4395], json_decode($rawValue, true, 512, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function tcaTypeCoordinateKeepsFloatsForWholeNumbers(): void
    {
        $entity = new Person();
        $entity->setCoordinate(new Coordinate(47.0, 15.0));

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($entity);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($entity);

        $rawValue = $this->getConnectionPool()
            ->getConnectionForTable('tx_blogexample_domain_model_person')
            ->select(['coordinate'], 'tx_blogexample_domain_model_person', ['uid' => $uid])
            ->fetchOne();

        // DataHandler compares strictly, integers would be recorded as a change on the next save
        self::assertSame(['lat' => 47.0, 'lng' => 15.0], json_decode($rawValue, true, 512, JSON_THROW_ON_ERROR));
    }
}
