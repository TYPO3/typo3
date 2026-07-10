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

namespace TYPO3\CMS\Backend\Form\Element;

use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Renders two number inputs (latitude/longitude) that compose a single JSON
 * value {"lat":<float>,"lng":<float>} written to a hidden field.
 *
 * This is rendered for type=coordinate.
 */
final class CoordinateElement extends AbstractFormElement
{
    /**
     * Default field wizards enabled for this element.
     *
     * @var array
     */
    protected $defaultFieldWizard = [
        'localizationStateSelector' => [
            'renderType' => 'localizationStateSelector',
        ],
        'otherLanguageContent' => [
            'renderType' => 'otherLanguageContent',
            'after' => ['localizationStateSelector'],
        ],
        'defaultLanguageDifferences' => [
            'renderType' => 'defaultLanguageDifferences',
            'after' => ['otherLanguageContent'],
        ],
    ];

    public function render(): array
    {
        $resultArray = $this->initializeResultArray();
        $parameterArray = $this->data['parameterArray'];
        $config = $parameterArray['fieldConf']['config'];

        $itemName = (string)$parameterArray['itemFormElName'];
        $fieldId = StringUtility::getUniqueId('formengine-coordinate-');
        $latId = $fieldId . '-lat';
        $lngId = $fieldId . '-lng';

        $scale = MathUtility::forceIntegerInRange(
            (int)($config['scale'] ?? Coordinate::DEFAULT_SCALE),
            0,
            Coordinate::MAXIMUM_SCALE
        );
        $step = $scale === 0 ? '1' : sprintf('0.%0' . $scale . 'd', 1);
        $pair = $config['coordinate'] ?? ['lat' => null, 'lng' => null];
        $latValue = $pair['lat'] !== null ? MathUtility::roundDecimalString((string)$pair['lat'], $scale) : '';
        $lngValue = $pair['lng'] !== null ? MathUtility::roundDecimalString((string)$pair['lng'], $scale) : '';
        $jsonValue = ($latValue !== '' && $lngValue !== '')
            ? json_encode(['lat' => (float)$latValue, 'lng' => (float)$lngValue], JSON_THROW_ON_ERROR)
            : '';

        $disabled = (bool)($config['readOnly'] ?? false);
        $languageService = $this->getLanguageService();
        $latLabel = $languageService->sL('core.core:coordinate.latitude');
        $lngLabel = $languageService->sL('core.core:coordinate.longitude');

        $latAttributes = [
            'type' => 'number',
            'id' => $latId,
            'class' => 'form-control t3js-coordinate-lat',
            'step' => $step,
            'min' => '-90',
            'max' => '90',
            'value' => $latValue,
            'data-formengine-validation-rules' => $this->getValidationDataAsJsonString($config),
        ];
        $lngAttributes = [
            'type' => 'number',
            'id' => $lngId,
            'class' => 'form-control t3js-coordinate-lng',
            'step' => $step,
            'min' => '-180',
            'max' => '180',
            'value' => $lngValue,
            'data-formengine-validation-rules' => $this->getValidationDataAsJsonString($config),
        ];
        if ($disabled) {
            $latAttributes['disabled'] = 'disabled';
            $lngAttributes['disabled'] = 'disabled';
        }

        $fieldInformationResult = $this->renderFieldInformation();
        $resultArray = $this->mergeChildReturnIntoExistingResult($resultArray, $fieldInformationResult, false);
        $fieldControlResult = $this->renderFieldControl();
        $fieldControlHtml = $fieldControlResult['html'];
        $resultArray = $this->mergeChildReturnIntoExistingResult($resultArray, $fieldControlResult, false);
        $fieldWizardResult = $this->renderFieldWizard();
        $fieldWizardHtml = $fieldWizardResult['html'];
        $resultArray = $this->mergeChildReturnIntoExistingResult($resultArray, $fieldWizardResult, false);

        $width = $this->formMaxWidth(MathUtility::forceIntegerInRange(
            $config['size'] ?? 30,
            $this->minimumInputWidth,
            $this->maxInputWidth
        ));

        $html = [];
        $html[] = $this->renderLabel($latId);
        $html[] = '<typo3-formengine-element-coordinate ' . GeneralUtility::implodeAttributes([
            'class' => 'formengine-field-item t3js-formengine-field-item',
            'data-field-name' => $itemName,
            'scale' => (string)$scale,
        ], true) . '>';
        $html[] =   $fieldInformationResult['html'];
        $html[] =   '<input type="hidden" name="' . htmlspecialchars($itemName) . '" value="' . htmlspecialchars($jsonValue) . '" class="t3js-coordinate-value"' . ($disabled ? ' disabled' : '') . ' />';
        $html[] =   '<div class="form-control-wrap" style="max-width: ' . $width . 'px">';
        $html[] =       '<div class="form-wizards-wrap">';
        $html[] =           '<div class="form-wizards-item-element">';
        $html[] =               '<div class="input-group">';
        $html[] =                   '<label class="input-group-text" for="' . $latId . '">' . htmlspecialchars($latLabel) . '</label>';
        $html[] =                   '<input ' . GeneralUtility::implodeAttributes($latAttributes, true) . ' />';
        $html[] =                   '<label class="input-group-text" for="' . $lngId . '">' . htmlspecialchars($lngLabel) . '</label>';
        $html[] =                   '<input ' . GeneralUtility::implodeAttributes($lngAttributes, true) . ' />';
        $html[] =               '</div>';
        $html[] =           '</div>';
        if (!$disabled && !empty($fieldControlHtml)) {
            $html[] =       '<div class="form-wizards-item-aside form-wizards-item-aside--field-control">';
            $html[] =           '<div class="btn-group">' . $fieldControlHtml . '</div>';
            $html[] =       '</div>';
        }
        if (!$disabled && !empty($fieldWizardHtml)) {
            $html[] =       '<div class="form-wizards-item-bottom">' . $fieldWizardHtml . '</div>';
        }
        $html[] =       '</div>';
        $html[] =   '</div>';
        $html[] = '</typo3-formengine-element-coordinate>';

        $resultArray['html'] = implode(LF, $html);
        $resultArray['javaScriptModules'][] = JavaScriptModuleInstruction::create(
            '@typo3/backend/form-engine/element/coordinate-element.js'
        );
        return $resultArray;
    }
}
