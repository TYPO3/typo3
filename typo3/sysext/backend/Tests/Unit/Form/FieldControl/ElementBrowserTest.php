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
use TYPO3\CMS\Backend\Form\FieldControl\ElementBrowser;
use TYPO3\CMS\Backend\Form\InlineStackProcessor;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ElementBrowserTest extends UnitTestCase
{
    #[Test]
    public function renderTrimsAllowedValuesFromConfigSection(): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => false,
            'tableName' => 'tt_content',
            'inlineStructure' => [],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => 'be_users, be_groups',
                    ],
                ],
            ],
        ]);

        $result = $elementBrowser->render();
        self::assertSame('be_users,be_groups', $result['linkAttributes']['data-allowed-types']);
    }

    #[Test]
    public function renderAddsRecordTypeOfRecord(): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'records',
            'isInlineChild' => false,
            'tableName' => 'tt_content',
            'recordTypeValue' => 'shortcut',
            'inlineStructure' => [],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => 'data[tt_content][1][records]',
                'fieldConf' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => 'tt_content',
                    ],
                ],
            ],
        ]);

        $result = $elementBrowser->render();
        self::assertSame('shortcut', $result['linkAttributes']['data-record-type']);
    }

    #[Test]
    public function renderTrimsAllowedValues(): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => false,
            'tableName' => 'tt_content',
            'inlineStructure' => [],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => [
                        'type' => 'file',
                        'allowed' => 'jpg, png',
                    ],
                ],
            ],
        ]);
        $result = $elementBrowser->render();
        self::assertSame('jpg,png', $result['linkAttributes']['data-allowed-types']);
    }

    public static function renderResolvesEntryPointDataProvider(): \Generator
    {
        yield 'Wildcard' => [
            [
                'type' => 'group',
                'allowed' => '*',
                'elementBrowserEntryPoints' => [
                    '_default' => 123,
                ],
            ],
            '123',
        ];
        yield 'One table' => [
            [
                'type' => 'group',
                'allowed' => 'pages',
                'elementBrowserEntryPoints' => [
                    'pages' => 123,
                ],
            ],
            '123',
        ];
        yield 'One table with default' => [
            [
                'type' => 'group',
                'allowed' => 'pages',
                'elementBrowserEntryPoints' => [
                    '_default' => 123,
                ],
            ],
            '123',
        ];
        yield 'One table with default and table definition' => [
            [
                'type' => 'group',
                'allowed' => 'pages',
                'elementBrowserEntryPoints' => [
                    '_default' => 123,
                    'pages' => 124,
                ],
            ],
            '123',
        ];
        yield 'One table with invalid configuration' => [
            [
                'type' => 'group',
                'allowed' => 'pages',
                'elementBrowserEntryPoints' => [
                    'some_table' => 123,
                ],
            ],
            '',
        ];
        yield 'Two tables without _default' => [
            [
                'type' => 'group',
                'allowed' => 'pages,some_table',
                'elementBrowserEntryPoints' => [
                    'pages' => 123,
                    'some_table' => 124,
                ],
            ],
            '',
        ];
        yield 'Two tables with _default' => [
            [
                'type' => 'group',
                'allowed' => 'pages,some_table',
                'elementBrowserEntryPoints' => [
                    '_default' => 123,
                    'pages' => 124,
                    'some_table' => 125,
                ],
            ],
            '123',
        ];
        yield 'Folder' => [
            [
                'type' => 'folder',
                'elementBrowserEntryPoints' => [
                    '_default' => '1:/storage/',
                ],
            ],
            '1:/storage/',
        ];
        yield 'Folder without mandatory _default' => [
            [
                'type' => 'folder',
                'elementBrowserEntryPoints' => [
                    'file' => 123,
                ],
            ],
            '',
        ];
        yield 'Entry point is not escaped' => [ // Escaping is later done by calling code (FieldControl::render())
            [
                'type' => 'folder',
                'elementBrowserEntryPoints' => [
                    '_default' => '1:/<script>alert(1)</script>/',
                ],
            ],
            '1:/<script>alert(1)</script>/',
        ];
        yield 'Pid placeholder is resolved' => [
            [
                'type' => 'group',
                'allowed' => '*',
                'elementBrowserEntryPoints' => [
                    '_default' => '###CURRENT_PID###',
                ],
            ],
            '123',
        ];
        yield 'Site placeholder is resolved' => [
            [
                'type' => 'group',
                'allowed' => '*',
                'elementBrowserEntryPoints' => [
                    '_default' => '###SITEROOT###',
                ],
            ],
            '123',
        ];
    }

    #[DataProvider('renderResolvesEntryPointDataProvider')]
    #[Test]
    public function renderResolvesEntryPoint(array $config, string $expected): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => false,
            'effectivePid' => 123,
            'site' => new Site('some-site', 123, []),
            'tableName' => 'tt_content',
            'inlineStructure' => [],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => $config,
                ],
            ],
        ]);
        $result = $elementBrowser->render();
        self::assertEquals($expected, $result['linkAttributes']['data-entry-point'] ?? '');
    }

    public static function renderUsesElementBrowserTypeDataProvider(): \Generator
    {
        yield 'database browser for records' => [
            'config' => ['type' => 'group', 'allowed' => 'pages,tt_content'],
            'inlineParentConfig' => [],
            'expectedMode' => 'db',
            'expectedAllowedTypes' => 'pages,tt_content',
        ];
        yield 'file browser for sys_file' => [
            'config' => ['type' => 'group', 'allowed' => 'sys_file'],
            'inlineParentConfig' => [],
            'expectedMode' => 'file',
            'expectedAllowedTypes' => '',
        ];
        yield 'configured element browser' => [
            'config' => ['type' => 'group', 'allowed' => 'tx_custom_table', 'appearance' => ['elementBrowserType' => 'custom_browser']],
            'inlineParentConfig' => [],
            'expectedMode' => 'custom_browser',
            'expectedAllowedTypes' => 'tx_custom_table',
        ];
        yield 'configured database browser for sys_file' => [
            'config' => ['type' => 'group', 'allowed' => 'sys_file', 'appearance' => ['elementBrowserType' => 'db']],
            'inlineParentConfig' => [],
            'expectedMode' => 'db',
            'expectedAllowedTypes' => 'sys_file',
        ];
        yield 'file browser with file extensions of a parent file field' => [
            'config' => ['type' => 'group', 'allowed' => 'sys_file', 'appearance' => ['elementBrowserType' => 'custom_browser']],
            'inlineParentConfig' => ['type' => 'file', 'allowed' => 'jpg, png'],
            'expectedMode' => 'file',
            'expectedAllowedTypes' => 'jpg,png',
        ];
    }

    #[DataProvider('renderUsesElementBrowserTypeDataProvider')]
    #[Test]
    public function renderUsesElementBrowserType(array $config, array $inlineParentConfig, string $expectedMode, string $expectedAllowedTypes): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => $inlineParentConfig !== [],
            'inlineParentConfig' => $inlineParentConfig,
            'tableName' => 'tt_content',
            'inlineStructure' => [],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => $config,
                ],
            ],
        ]);
        $result = $elementBrowser->render();
        self::assertSame($expectedMode, $result['linkAttributes']['data-mode']);
        self::assertSame($expectedAllowedTypes, $result['linkAttributes']['data-allowed-types']);
    }

    #[Test]
    public function renderUsesCustomTitle(): void
    {
        $title = 'Custom title';
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => false,
            'tableName' => 'tt_content',
            'renderData' => [
                'fieldControlOptions' => [
                    'title' => $title,
                ],
            ],
            'inlineStructure' => [],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => 'pages',
                    ],
                ],
            ],
        ]);
        $result = $elementBrowser->render();
        self::assertSame($title, $result['title']);
    }

    #[Test]
    public function renderUsesFallbackTitle(): void
    {
        $elementBrowser = new ElementBrowser(self::createStub(InlineStackProcessor::class));
        $elementBrowser->setData([
            'fieldName' => 'somefield',
            'isInlineChild' => false,
            'tableName' => 'tt_content',
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'inlineStructure' => [],
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldConf' => [
                    'config' => [
                        'type' => 'user',
                        'allowed' => 'pages',
                    ],
                ],
            ],
        ]);
        $result = $elementBrowser->render();
        self::assertSame('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.browse_elements', $result['title']);
    }
}
