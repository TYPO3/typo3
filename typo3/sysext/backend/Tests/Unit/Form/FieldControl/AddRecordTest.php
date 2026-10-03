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

namespace TYPO3\CMS\Backend\Tests\Unit\Form\FieldControl;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\FieldControl\AddRecord;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AddRecordTest extends UnitTestCase
{
    public static function renderResolvesPidMarkerDataProvider(): \Generator
    {
        yield 'CURRENT_PID of a new record' => [
            '###CURRENT_PID###',
            'NEW1234',
            '42',
        ];
        yield 'CURRENT_PID of an existing record' => [
            '###CURRENT_PID###',
            7,
            '42',
        ];
        yield 'PAGE_TSCONFIG_ID of a new record' => [
            '###PAGE_TSCONFIG_ID###',
            'NEW1234',
            '23',
        ];
        yield 'PAGE_TSCONFIG_ID of an existing record' => [
            '###PAGE_TSCONFIG_ID###',
            7,
            '23',
        ];
    }

    #[DataProvider('renderResolvesPidMarkerDataProvider')]
    #[Test]
    public function renderResolvesPidMarker(string $pidOption, int|string $uid, string $expectedPid): void
    {
        $routeParameters = [];
        $uriBuilderStub = self::createStub(UriBuilder::class);
        $uriBuilderStub->method('buildUriFromRoute')->willReturnCallback(
            static function (string $name, array $parameters) use (&$routeParameters): Uri {
                $routeParameters = $parameters;
                return new Uri('/typo3/wizard/record/add');
            }
        );

        $subject = new AddRecord($uriBuilderStub);
        $subject->setData([
            'tableName' => 'tx_parent',
            'fieldName' => 'children',
            'databaseRow' => [
                'uid' => $uid,
                'pid' => 42,
            ],
            'effectivePid' => 42,
            'returnUrl' => '',
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'tx_parent.' => [
                        'children.' => [
                            'PAGE_TSCONFIG_ID' => '23',
                        ],
                    ],
                ],
            ],
            'renderData' => [
                'fieldControlOptions' => [
                    'pid' => $pidOption,
                ],
            ],
            'parameterArray' => [
                'itemFormElName' => 'data[tx_parent][' . $uid . '][children]',
                'fieldConf' => [
                    'config' => [
                        'type' => 'select',
                        'foreign_table' => 'tx_child',
                    ],
                ],
            ],
        ]);
        $subject->render();

        self::assertSame($expectedPid, $routeParameters['P']['params']['pid']);
    }
}
