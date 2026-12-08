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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Container;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Behavior\ReloadOnFieldChange;
use TYPO3\CMS\Backend\Form\Behavior\UpdateValueOnFieldChange;
use TYPO3\CMS\Backend\Form\Container\InlineControlContainer;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\SchemaCollection;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class InlineControlContainerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['BE_USER'] = new BackendUserAuthentication();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    #[Test]
    public function renderEmitsReloadOnFieldChangeOnContainer(): void
    {
        $result = $this->renderWithFieldChangeFunc([
            'TBE_EDITOR_fieldChanged' => new UpdateValueOnFieldChange('tx_table', '123', 'children', 'data[tx_table][123][children]'),
            'record_type_changed' => new ReloadOnFieldChange(true),
        ]);

        self::assertStringContainsString('data-formengine-on-field-change="', $result);
        self::assertStringContainsString('typo3-backend-form-reload', $result);
        self::assertStringNotContainsString('typo3-backend-form-update-value', $result);
    }

    #[Test]
    public function renderOmitsFieldChangeAttributeOnContainerWithoutReload(): void
    {
        $result = $this->renderWithFieldChangeFunc([
            'TBE_EDITOR_fieldChanged' => new UpdateValueOnFieldChange('tx_table', '123', 'children', 'data[tx_table][123][children]'),
        ]);

        self::assertStringNotContainsString('data-formengine-on-field-change', $result);
    }

    public static function renderUsesElementBrowserTypeForPossibleRecordsSelectorDataProvider(): \Generator
    {
        yield 'database browser for records' => [
            'allowed' => 'pages,tt_content',
            'appearance' => [],
            'expectedMode' => 'db',
            'expectedAllowedTypes' => 'pages,tt_content',
        ];
        yield 'file browser for sys_file' => [
            'allowed' => 'sys_file',
            'appearance' => [],
            'expectedMode' => 'file',
            'expectedAllowedTypes' => '',
        ];
        yield 'configured element browser' => [
            'allowed' => 'tx_custom_table',
            'appearance' => ['elementBrowserType' => 'custom_browser'],
            'expectedMode' => 'custom_browser',
            'expectedAllowedTypes' => 'tx_custom_table',
        ];
        yield 'configured database browser for sys_file' => [
            'allowed' => 'sys_file',
            'appearance' => ['elementBrowserType' => 'db'],
            'expectedMode' => 'db',
            'expectedAllowedTypes' => 'sys_file',
        ];
    }

    #[DataProvider('renderUsesElementBrowserTypeForPossibleRecordsSelectorDataProvider')]
    #[Test]
    public function renderUsesElementBrowserTypeForPossibleRecordsSelector(string $allowed, array $appearance, string $expectedMode, string $expectedAllowedTypes): void
    {
        $result = $this->render([], [
            'foreign_selector' => 'uid_foreign',
            'selectorOrUniqueConfiguration' => [
                'config' => [
                    'type' => 'group',
                    'allowed' => $allowed,
                    'appearance' => $appearance,
                ],
            ],
            'appearance' => ['levelLinksPosition' => 'top'],
        ]);

        self::assertMatchesRegularExpression(
            '/<button type="button" class="btn btn-default t3js-element-browser" data-mode="' . preg_quote($expectedMode, '/') . '"\\s+data-allowed-types="' . preg_quote($expectedAllowedTypes, '/') . '"/',
            $result
        );
    }

    private function renderWithFieldChangeFunc(array $fieldChangeFunc): string
    {
        return $this->render($fieldChangeFunc, []);
    }

    private function render(array $fieldChangeFunc, array $config): string
    {
        $subject = $this->get(InlineControlContainer::class);
        $subject->setData([
            'inlineData' => [],
            'inlineStructure' => [],
            'inlineFirstPid' => 123,
            'fieldName' => 'children',
            'tableName' => 'tx_table',
            'renderType' => 'inline',
            'databaseRow' => ['uid' => 123],
            'tabAndInlineStack' => '',
            'request' => new ServerRequest()
                ->withAttribute('route', new Route('', []))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE),
            'parameterArray' => [
                'itemFormElName' => '',
                'fieldChangeFunc' => $fieldChangeFunc,
                'fieldConf' => [
                    'label' => 'foobar',
                    'config' => [
                        'type' => 'inline',
                        'foreign_table' => 'tx_child_table',
                        'minitems' => 0,
                        'maxitems' => 10,
                        'appearance' => ['levelLinksPosition' => 'top'],
                        ...$config,
                    ],
                    'children' => [],
                ],
            ],
            'returnUrl' => '',
            'tcaSchemata' => new SchemaCollection([]),
        ]);
        return $subject->render()['html'];
    }
}
