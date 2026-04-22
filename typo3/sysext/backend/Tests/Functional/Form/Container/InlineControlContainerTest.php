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

    private function renderWithFieldChangeFunc(array $fieldChangeFunc): string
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
            'request' => (new ServerRequest())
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
