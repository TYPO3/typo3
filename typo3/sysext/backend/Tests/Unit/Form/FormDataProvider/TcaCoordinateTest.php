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

namespace TYPO3\CMS\Backend\Tests\Unit\Form\FormDataProvider;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaCoordinate;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TcaCoordinateTest extends UnitTestCase
{
    #[Test]
    public function addDataDecodesJsonIntoLatLng(): void
    {
        $input = [
            'databaseRow' => ['location' => '{"lat":47.0707,"lng":15.4395}'],
            'processedTca' => ['columns' => ['location' => ['config' => ['type' => 'coordinate']]]],
        ];
        $result = new TcaCoordinate()->addData($input);
        self::assertSame(
            ['lat' => 47.0707, 'lng' => 15.4395],
            $result['processedTca']['columns']['location']['config']['coordinate']
        );
    }

    #[Test]
    public function addDataYieldsNullPairForEmptyValue(): void
    {
        $input = [
            'databaseRow' => ['location' => null],
            'processedTca' => ['columns' => ['location' => ['config' => ['type' => 'coordinate']]]],
        ];
        $result = new TcaCoordinate()->addData($input);
        self::assertSame(
            ['lat' => null, 'lng' => null],
            $result['processedTca']['columns']['location']['config']['coordinate']
        );
    }

    #[Test]
    public function addDataIgnoresNonCoordinateColumns(): void
    {
        $input = [
            'databaseRow' => ['title' => 'x'],
            'processedTca' => ['columns' => ['title' => ['config' => ['type' => 'input']]]],
        ];
        $result = new TcaCoordinate()->addData($input);
        self::assertArrayNotHasKey('coordinate', $result['processedTca']['columns']['title']['config']);
    }
}
