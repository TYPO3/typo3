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

namespace TYPO3\CMS\Backend\Tests\Unit\Configuration\TCA;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Configuration\TCA\ItemsProcessorFunctions;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ItemsProcessorFunctionsTest extends UnitTestCase
{
    public static function countryVariantFlagsDataProvider(): array
    {
        return [
            'Bonaire' => ['bq-bo', 'Bonaire, Sint Eustatius and Saba - BO'],
            'Saba' => ['bq-sa', 'Bonaire, Sint Eustatius and Saba - SA'],
            'Sint Eustatius' => ['bq-se', 'Bonaire, Sint Eustatius and Saba - SE'],
            'United Kingdom' => ['gb-ukm', 'United Kingdom - UKM'],
        ];
    }

    #[DataProvider('countryVariantFlagsDataProvider')]
    #[Test]
    public function populateFlagsOffersCountryVariantFlags(string $value, string $label): void
    {
        GeneralUtility::addInstance(CountryProvider::class, new CountryProvider(new NoopEventDispatcher()));
        $fieldConfiguration = ['items' => []];

        new ItemsProcessorFunctions()->populateFlags($fieldConfiguration);

        self::assertContains(
            ['label' => $label, 'value' => $value, 'icon' => 'flags-' . $value, 'group' => 'countries'],
            $fieldConfiguration['items']
        );
    }
}
