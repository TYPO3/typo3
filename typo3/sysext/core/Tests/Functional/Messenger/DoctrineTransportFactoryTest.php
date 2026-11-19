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

namespace TYPO3\CMS\Core\Tests\Functional\Messenger;

use Doctrine\DBAL\Exception\ConnectionException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Messenger\DoctrineTransportFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DoctrineTransportFactoryTest extends FunctionalTestCase
{
    private function createSubject(): DoctrineTransportFactory
    {
        return new DoctrineTransportFactory(
            $this->get(SerializerInterface::class),
            $this->get(ConnectionPool::class),
        );
    }

    private function assertMessageCanBeSentAndCounted(): void
    {
        $transport = $this->createSubject()->createTransport(['queue_name' => 'factorytest']);
        $transport->send(new Envelope(new \stdClass()));
        self::assertSame(1, $transport->getMessageCount());
    }

    /**
     * The test instance may rely on the default port of the driver.
     */
    private function getPort(array $connectionParams): int
    {
        return (int)($connectionParams['port'] ?? (str_contains((string)$connectionParams['driver'], 'pgsql') ? 5432 : 3306));
    }

    /**
     * The transports are created when the messenger commands are instantiated,
     * which must work without a database connection, e.g. to list the commands.
     * An eager connection is only detectable on server DBMS, as the SQLite
     * platform is determined without connecting.
     */
    #[Test]
    public function createTransportDoesNotConnectToTheDatabase(): void
    {
        $connectionParams = &$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'];
        if (str_contains((string)$connectionParams['driver'], 'sqlite')) {
            $connectionParams['path'] = Environment::getVarPath() . '/not-existing-directory/database.sqlite';
        } else {
            $connectionParams['dbname'] = 'not_existing_database';
        }

        $transport = $this->createSubject()->createTransport(['queue_name' => 'factorytest']);

        try {
            $transport->getMessageCount();
            self::fail('Expected the transport to connect to the not existing database on first use');
        } catch (TransportException $e) {
            self::assertInstanceOf(ConnectionException::class, $e->getPrevious());
        }
    }

    #[Test]
    #[Group('not-sqlite')]
    public function createTransportHandlesPortConfiguredAsString(): void
    {
        $connectionParams = &$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'];
        $connectionParams['port'] = (string)$this->getPort($connectionParams);

        $this->assertMessageCanBeSentAndCounted();
    }

    #[Test]
    public function createTransportHandlesUrlBasedConnectionConfiguration(): void
    {
        $connectionParams = &$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'];
        $scheme = str_replace('_', '-', (string)$connectionParams['driver']);
        if (str_contains($scheme, 'sqlite')) {
            $url = $scheme . ':///' . $connectionParams['path'];
        } else {
            $url = sprintf(
                '%s://%s:%s@%s:%s/%s',
                $scheme,
                rawurlencode((string)$connectionParams['user']),
                rawurlencode((string)$connectionParams['password']),
                $connectionParams['host'],
                $this->getPort($connectionParams),
                rawurlencode((string)$connectionParams['dbname']),
            );
        }
        unset(
            $connectionParams['driver'],
            $connectionParams['host'],
            $connectionParams['port'],
            $connectionParams['user'],
            $connectionParams['password'],
            $connectionParams['dbname'],
            $connectionParams['path'],
        );
        $connectionParams['url'] = $url;

        $this->assertMessageCanBeSentAndCounted();
    }
}
