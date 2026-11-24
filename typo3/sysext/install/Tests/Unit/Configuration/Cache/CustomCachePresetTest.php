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

namespace TYPO3\CMS\Install\Tests\Unit\Configuration\Cache;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\ApcuBackend;
use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\Backend\RedisBackend;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Configuration\ConfigurationManager;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Install\Configuration\Cache\CustomCachePreset;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CustomCachePresetTest extends UnitTestCase
{
    public static function getConfigurationValuesHandlesOptionsOfPreviousBackendDataProvider(): \Generator
    {
        yield 'compression of database backend is removed for APCu backend' => [
            ApcuBackend::class,
            ['compression' => true],
            ['SYS/caching/cacheConfigurations/pages/options/compression' => '__UNSET'],
        ];
        yield 'compression of database backend is removed for file backend' => [
            FileBackend::class,
            ['compression' => true, 'compressionLevel' => 9, 'defaultLifetime' => 3600],
            [
                'SYS/caching/cacheConfigurations/pages/options/compression' => '__UNSET',
                'SYS/caching/cacheConfigurations/pages/options/compressionLevel' => '__UNSET',
            ],
        ];
        yield 'compression is kept for Redis backend' => [
            RedisBackend::class,
            ['compression' => true, 'compressionLevel' => 9],
            [],
        ];
        yield 'compression is kept for database backend' => [
            Typo3DatabaseBackend::class,
            ['compression' => true],
            [],
        ];
        yield 'options of an unknown backend class are kept' => [
            'Vendor\\Extension\\Cache\\NonExistingBackend',
            ['compression' => true],
            [],
        ];
    }

    #[DataProvider('getConfigurationValuesHandlesOptionsOfPreviousBackendDataProvider')]
    #[Test]
    public function getConfigurationValuesHandlesOptionsOfPreviousBackend(string $pagesBackend, array $currentPagesOptions, array $expectedOptionValues): void
    {
        $currentConfiguration = [
            'SYS' => [
                'caching' => [
                    'cacheConfigurations' => [
                        'hash' => ['backend' => Typo3DatabaseBackend::class, 'options' => []],
                        'pages' => ['backend' => Typo3DatabaseBackend::class, 'options' => $currentPagesOptions],
                        'rootline' => ['backend' => Typo3DatabaseBackend::class, 'options' => ['defaultLifetime' => 2592000]],
                    ],
                ],
            ],
        ];
        $configurationManager = self::createStub(ConfigurationManager::class);
        $configurationManager->method('getConfigurationValueByPath')->willReturnCallback(
            static fn(string $path): mixed => ArrayUtility::getValueByPath($currentConfiguration, $path)
        );

        $subject = new CustomCachePreset($configurationManager);
        $subject->setPostValues([
            'enable' => 'Custom',
            'Custom' => [
                'SYS/caching/cacheConfigurations/hash/backend' => Typo3DatabaseBackend::class,
                'SYS/caching/cacheConfigurations/pages/backend' => $pagesBackend,
                'SYS/caching/cacheConfigurations/rootline/backend' => FileBackend::class,
            ],
        ]);

        $expected = array_merge([
            'SYS/caching/cacheConfigurations/hash/backend' => Typo3DatabaseBackend::class,
            'SYS/caching/cacheConfigurations/pages/backend' => $pagesBackend,
            'SYS/caching/cacheConfigurations/rootline/backend' => FileBackend::class,
        ], $expectedOptionValues);
        self::assertEquals($expected, $subject->getConfigurationValues());
    }
}
