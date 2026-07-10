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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Element;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Element\CoordinateElement;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CoordinateElementTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['BE_USER'] = new BackendUserAuthentication();
        $GLOBALS['BE_USER']->user = ['uid' => 1, 'admin' => 1];
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    #[Test]
    public function inputsAreLabelled(): void
    {
        $result = $this->render([]);

        $labels = [];
        foreach ($this->parse($result)->querySelectorAll('label.input-group-text') as $label) {
            $labels[] = $label->textContent;
        }
        self::assertSame(['Latitude', 'Longitude'], $labels);
    }

    #[Test]
    public function readOnlyFieldSubmitsNoValue(): void
    {
        $result = $this->render(['readOnly' => true], ['lat' => 47.0707, 'lng' => 15.4395]);

        $document = $this->parse($result);
        self::assertSame('47.070700', $document->querySelector('.t3js-coordinate-lat')->getAttribute('value'));
        self::assertCount(0, $document->querySelectorAll('input[name]:not([disabled])'));
    }

    #[Test]
    public function inputsUseDefaultScaleOfSix(): void
    {
        $result = $this->render([], ['lat' => 47.07071234, 'lng' => 1.0E-7]);

        $document = $this->parse($result);
        self::assertSame('0.000001', $document->querySelector('.t3js-coordinate-lat')->getAttribute('step'));
        self::assertSame('47.070712', $document->querySelector('.t3js-coordinate-lat')->getAttribute('value'));
        self::assertSame('0.000000', $document->querySelector('.t3js-coordinate-lng')->getAttribute('value'));
        self::assertSame('6', $document->querySelector('typo3-formengine-element-coordinate')->getAttribute('scale'));
    }

    #[Test]
    public function inputsUseConfiguredScale(): void
    {
        $result = $this->render(['scale' => 2], ['lat' => 47.0757, 'lng' => 15.4344]);

        $document = $this->parse($result);
        self::assertSame('0.01', $document->querySelector('.t3js-coordinate-lng')->getAttribute('step'));
        self::assertSame('47.08', $document->querySelector('.t3js-coordinate-lat')->getAttribute('value'));
        self::assertSame('15.43', $document->querySelector('.t3js-coordinate-lng')->getAttribute('value'));
    }

    #[Test]
    public function scaleZeroUsesIntegerStep(): void
    {
        $result = $this->render(['scale' => 0], ['lat' => 47.5, 'lng' => 15.4]);

        $document = $this->parse($result);
        self::assertSame('1', $document->querySelector('.t3js-coordinate-lat')->getAttribute('step'));
        self::assertSame('48', $document->querySelector('.t3js-coordinate-lat')->getAttribute('value'));
    }

    private function render(array $config, ?array $coordinate = null): array
    {
        $config = ['type' => 'coordinate', ...$config];
        $processedConfig = [...$config, 'coordinate' => $coordinate ?? ['lat' => null, 'lng' => null]];
        $node = $this->get(CoordinateElement::class);
        $node->setData([
            'request' => new ServerRequest(),
            'tableName' => 'tx_test',
            'fieldName' => 'location',
            'databaseRow' => ['uid' => 42],
            'processedTca' => ['columns' => ['location' => ['config' => $processedConfig]]],
            'parameterArray' => [
                'itemFormElValue' => '',
                'itemFormElName' => 'data[tx_test][42][location]',
                'fieldConf' => ['label' => 'Location', 'config' => $processedConfig],
            ],
        ]);
        return $node->render();
    }

    private function parse(array $result): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . $result['html'], LIBXML_NOERROR);
    }
}
