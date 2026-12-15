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

namespace TYPO3\CMS\Core\Tests\Unit\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionParamsResolver;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ConnectionParamsResolverTest extends UnitTestCase
{
    public static function resolveReturnsNormalizedParametersDataProvider(): \Generator
    {
        yield 'port given as string is cast to integer' => [
            ['driver' => 'mysqli', 'host' => 'db', 'port' => '3306'],
            ['driver' => 'mysqli', 'host' => 'db', 'port' => 3306, 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
        yield 'port without value is cast to integer' => [
            ['driver' => 'mysqli', 'host' => 'db', 'port' => null],
            ['driver' => 'mysqli', 'host' => 'db', 'port' => 0, 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
        yield 'empty url is not parsed' => [
            ['url' => '', 'driver' => 'pdo_sqlite', 'path' => 'typo3.sqlite'],
            ['url' => '', 'driver' => 'pdo_sqlite', 'path' => 'typo3.sqlite', 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
        yield 'url is parsed and overrides parameters' => [
            ['url' => 'pdo-pgsql://user:password@host:5432/database', 'driver' => 'mysqli', 'port' => 1234],
            ['driver' => 'pdo_pgsql', 'port' => 5432, 'host' => 'host', 'user' => 'user', 'password' => 'password', 'dbname' => 'database', 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
        yield 'configured charset is kept' => [
            ['driver' => 'pdo_sqlite', 'charset' => 'utf8mb4'],
            ['driver' => 'pdo_sqlite', 'charset' => 'utf8mb4', 'wrapperClass' => Connection::class],
        ];
        yield 'table options are removed for drivers not supporting them' => [
            ['driver' => 'pdo_pgsql', 'tableoptions' => ['engine' => 'InnoDB'], 'defaultTableOptions' => ['charset' => 'utf8mb4']],
            ['driver' => 'pdo_pgsql', 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
        yield 'unsupported default table options are removed for MySQL drivers' => [
            ['driver' => 'pdo_mysql', 'tableoptions' => ['engine' => 'MyISAM'], 'defaultTableOptions' => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'engine' => 'InnoDB', 'row_format' => 'DYNAMIC']],
            ['driver' => 'pdo_mysql', 'defaultTableOptions' => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'engine' => 'InnoDB'], 'wrapperClass' => Connection::class, 'charset' => 'utf8'],
        ];
    }

    #[DataProvider('resolveReturnsNormalizedParametersDataProvider')]
    #[Test]
    public function resolveReturnsNormalizedParameters(array $connectionParams, array $expected): void
    {
        self::assertSame($expected, new ConnectionParamsResolver()->resolve('Default', $connectionParams));
    }

    public static function resolveThrowsExceptionForInvalidParametersDataProvider(): \Generator
    {
        yield 'no parameters configured' => [[], \RuntimeException::class, 1459422492];
        yield 'malformed url' => [['url' => 'mysqli://user:pass@:abc/db'], \UnexpectedValueException::class, 1750964898];
        yield 'wrapper class not extending the TYPO3 connection' => [['driver' => 'mysqli', 'wrapperClass' => \stdClass::class], \UnexpectedValueException::class, 1459422968];
    }

    /**
     * @param class-string<\Throwable> $exceptionClass
     */
    #[DataProvider('resolveThrowsExceptionForInvalidParametersDataProvider')]
    #[Test]
    public function resolveThrowsExceptionForInvalidParameters(array $connectionParams, string $exceptionClass, int $exceptionCode): void
    {
        $this->expectException($exceptionClass);
        $this->expectExceptionCode($exceptionCode);
        new ConnectionParamsResolver()->resolve('Default', $connectionParams);
    }
}
