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

namespace TYPO3\CMS\Extbase\Tests\Unit\Persistence;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Service\DependencyOrderingService;
use TYPO3\CMS\Extbase\Persistence\ClassesConfigurationFactory;
use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\A;
use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\B;
use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\C;
use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\Entity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ClassesConfigurationFactoryTest extends UnitTestCase
{
    #[Test]
    public function inheritPropertiesFromParentClasses(): void
    {
        $classesConfigurationFactory = new ClassesConfigurationFactory(new NullFrontend('extbase'), new PackageManager(new DependencyOrderingService()), 'PersistenceClasses');

        $classes = [
            A::class => [
                'properties' => [
                    'propertiesFromA' => [
                        'fieldName' => 'field_name_a',
                    ],
                ],
            ],
            B::class => [
                'properties' => [
                    'propertiesFromA' => [
                        'fieldName' => 'field_name_z',
                    ],
                    'propertiesFromB' => [
                        'fieldName' => 'field_name_b',
                    ],
                ],
            ],
            C::class => [
                'properties' => [
                    'columnNameC' => [
                        'fieldName' => 'field_name_c',
                    ],
                ],
            ],
        ];

        $reflectionMethod = new \ReflectionClass($classesConfigurationFactory)
            ->getMethod('inheritPropertiesFromParentClasses');
        $classes = $reflectionMethod->invoke($classesConfigurationFactory, $classes);

        self::assertSame(
            [
                A::class => [
                    'properties' => [
                        'propertiesFromA' => [
                            'fieldName' => 'field_name_a',
                        ],
                    ],
                ],
                B::class => [
                    'properties' => [
                        'propertiesFromA' => [
                            'fieldName' => 'field_name_z',
                        ],
                        'propertiesFromB' => [
                            'fieldName' => 'field_name_b',
                        ],
                    ],
                ],
                C::class => [
                    'properties' => [
                        'propertiesFromA' => [
                            'fieldName' => 'field_name_z',
                        ],
                        'propertiesFromB' => [
                            'fieldName' => 'field_name_b',
                        ],
                        'columnNameC' => [
                            'fieldName' => 'field_name_c',
                        ],
                    ],
                ],
            ],
            $classes
        );
    }

    #[Test]
    public function configurationFilesCannotOverwriteVariablesOfTheFactory(): void
    {
        $packageManagerStub = self::createStub(PackageManager::class);
        $packageManagerStub->method('getActivePackages')->willReturn([
            $this->createPackage('overwriting'),
            $this->createPackage('regular'),
        ]);
        $subject = new ClassesConfigurationFactory(new NullFrontend('extbase'), $packageManagerStub, 'PersistenceClasses');

        $classesConfiguration = $subject->createClassesConfiguration();

        self::assertSame('tx_overwriting', $classesConfiguration->getConfigurationFor(A::class)['tableName']);
        self::assertSame('tx_regular', $classesConfiguration->getConfigurationFor(Entity::class)['tableName']);
    }

    private function createPackage(string $name): PackageInterface
    {
        $package = self::createStub(PackageInterface::class);
        $package->method('getPackagePath')->willReturn(__DIR__ . '/Fixture/ScopedRequire/' . $name . '/');
        return $package;
    }
}
