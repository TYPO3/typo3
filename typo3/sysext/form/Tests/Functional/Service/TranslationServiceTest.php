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

namespace TYPO3\CMS\Form\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Localization\TranslationDomainMapper;
use TYPO3\CMS\Core\Localization\TranslationDomainResolver;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Translation\FormTranslationKeychainBuilder;
use TYPO3\CMS\Form\Service\TranslationService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TranslationServiceTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private TranslationService $subject;
    protected array $coreExtensionsToLoad = ['form'];
    protected array $testExtensionsToLoad = ['typo3/sysext/form/Tests/Functional/Fixtures/Extensions/form_labels'];
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/form/Tests/Functional/Service/Fixtures/FormTranslations/' => 'fileadmin/form_translations/',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->subject = new TranslationService(
            $this->get(LanguageServiceFactory::class),
            new Locales(),
            new FormTranslationKeychainBuilder(),
            $this->get(TranslationDomainResolver::class),
            $this->get(TranslationDomainMapper::class),
        );
    }

    #[Test]
    public function translateResolvesFullExtPath(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM EN', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nextButtonLabel'
        ));
    }

    #[Test]
    public function translateResolvesFullLLLExtPath(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM EN', $this->subject->translate(
            'LLL:' . $xlfPath . ':element.Page.renderingOptions.nextButtonLabel'
        ));
    }

    #[Test]
    public function translateResolvesExistingKeyEvenIfDefaultValueIsGiven(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM EN', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nextButtonLabel',
            null,
            null,
            null,
            'defaultValue'
        ));
    }

    #[Test]
    public function translateReturnsEmptyStringForNonExistingKey(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nonExisting'
        ));
    }

    #[Test]
    public function translateReturnsDefaultValueForNonExistingKey(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('defaultValue', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nonExisting',
            null,
            null,
            null,
            'defaultValue'
        ));
    }

    #[Test]
    public function translateResolvesExistingKeyForLanguage(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM DE', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nextButtonLabel',
            null,
            null,
            'de'
        ));
    }

    #[Test]
    public function translateReturnsDefaultValueForNonExistingKeyWithLanguage(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('defaultValue', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nonExisting',
            null,
            null,
            'de',
            'defaultValue'
        ));
    }

    #[Test]
    public function translateReturnsEmptyStringForNonExistingKeyWithLanguage(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('', $this->subject->translate(
            $xlfPath . ':element.Page.renderingOptions.nonExisting',
            null,
            null,
            'de'
        ));
    }

    #[Test]
    public function translateResolvesKeyWithSeparateExtFilePath(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM EN', $this->subject->translate(
            'element.Page.renderingOptions.nextButtonLabel',
            null,
            $xlfPath
        ));
    }

    #[Test]
    public function translateResolvesKeyWithSeparateLLLExtFilePath(): void
    {
        $xlfPath = 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf';
        self::assertEquals('FORM EN', $this->subject->translate(
            'element.Page.renderingOptions.nextButtonLabel',
            null,
            'LLL:' . $xlfPath
        ));
    }

    public static function translateResolvesLabelKeyContainingColonDataProvider(): array
    {
        $labelKey = 'colontest.element.position.properties.options.Skilehrer:in';
        $fileadminPath = 'fileadmin/form_translations/colontest.xlf';
        $extPath = 'EXT:form_labels/Resources/Private/Language/locallang_colon.xlf';
        return [
            'fileadmin path in key' => [$fileadminPath . ':' . $labelKey, null],
            'fileadmin path as separate argument' => [$labelKey, $fileadminPath],
            'EXT path in key' => [$extPath . ':' . $labelKey, null],
            'LLL:EXT path in key' => ['LLL:' . $extPath . ':' . $labelKey, null],
            'EXT path as separate argument' => [$labelKey, $extPath],
        ];
    }

    #[Test]
    #[DataProvider('translateResolvesLabelKeyContainingColonDataProvider')]
    public function translateResolvesLabelKeyContainingColon(string $key, ?string $locallangPathAndFilename): void
    {
        self::assertSame('Ski instructor', $this->subject->translate($key, null, $locallangPathAndFilename));
    }

    public static function translateFormElementValueResolvesOptionValueContainingColonDataProvider(): array
    {
        return [
            'fileadmin translation file' => ['fileadmin/form_translations/colontest.xlf'],
            'EXT translation file' => ['EXT:form_labels/Resources/Private/Language/locallang_colon.xlf'],
        ];
    }

    #[Test]
    #[DataProvider('translateFormElementValueResolvesOptionValueContainingColonDataProvider')]
    public function translateFormElementValueResolvesOptionValueContainingColon(string $translationFile): void
    {
        $renderingOptions = [
            'translation' => [
                'translationFiles' => [20 => $translationFile],
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement('position', 'SingleSelect');
        $formElement->setOptions([
            'properties' => [
                'options' => [
                    'Skilehrer:in' => 'Skilehrer:in',
                    'Snowboardlehrer' => 'Snowboardlehrer',
                ],
            ],
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn('colontest');
        $formRuntimeStub->method('getRenderingOptions')->willReturn($renderingOptions);

        $expected = [
            'Skilehrer:in' => 'Ski instructor',
            'Snowboardlehrer' => 'Snowboardlehrer',
        ];
        self::assertSame($expected, $this->subject->translateFormElementValue($formElement, ['options'], $formRuntimeStub));
    }

    #[Test]
    public function translateSingleValueTranslatesSingleValue(): void
    {
        self::assertSame(
            'FORM EN',
            $this->subject->translateSingleValue('form_labels.form:element.Page.renderingOptions.nextButtonLabel'),
        );
    }

    #[Test]
    public function translateValuesRecursiveTranslateRecursive(): void
    {
        $input = [
            'Stan' => [
                'Steve' => 'Roger',
            ],
            [
                'Francine' => [
                    'Klaus' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                    'Lisa' => 'form_labels.form:form-runtime-identifier.element.form-element-identifier.properties.label',
                ],
            ],
        ];
        $expected = [
            'Stan' => [
                'Steve' => 'Roger',
            ],
            [
                'Francine' => [
                    'Klaus' => 'FORM EN',
                    'Lisa' => 'form-runtime-identifier form-element-identifier LABEL EN',
                ],
            ],
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive($input));
    }

    public static function translateFormElementValueFluidAdditionalAttributesDataProvider(): array
    {
        return [
            [null, []],
            [[], []],
            ['foo', []],
            [['foo' => 'bar'], ['foo' => 'bar']],
            [['aria-label' => 'some label'], ['aria-label' => 'form-element-identifier ARIA-LABEL EN']],
        ];
    }

    #[Test]
    #[DataProvider('translateFormElementValueFluidAdditionalAttributesDataProvider')]
    public function translateFormElementValueTranslatesFluidAdditionalAttributes(mixed $fluidAdditionalAttributes, array $expected): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'renderingOptions' => $formElementRenderingOptions,
            'properties' => [
                'fluidAdditionalAttributes' => $fluidAdditionalAttributes,
            ],
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['fluidAdditionalAttributes'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormEngineFinisherOptionsTranslatesSuitableFormEngineConfigAndExcludesOtherConfigFromTranslation(): void
    {
        $input = [
            'subject' => [
                'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                'description' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                'config' => [
                    'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                    'placeholder' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                    'default' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                ],
            ],
            'recipients' => [
                'title' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                'section' => true,
                'el' => [
                    '_arrayContainer' => [
                        'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        'title' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        'el' => [
                            'email' => [
                                'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                'config' => [
                                    'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'translation' => [
                'language' => [
                    'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                    'config' => [
                        'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        'items' => [
                            5 => [
                                'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                'value' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                'group' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            ],
                            10 => [
                                'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            ],
                        ],
                        'itemGroups' => [
                            'group1' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        ],
                    ],
                ],
            ],
        ];

        $expected = [
            'subject' => [
                'label' => 'FORM EN',
                'description' => 'FORM EN',
                'config' => [
                    'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                    'placeholder' => 'FORM EN',
                    'default' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                ],
            ],
            'recipients' => [
                'title' => 'FORM EN',
                'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                'section' => true,
                'el' => [
                    '_arrayContainer' => [
                        'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        'title' => 'FORM EN',
                        'el' => [
                            'email' => [
                                'label' => 'FORM EN',
                                'config' => [
                                    'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'translation' => [
                'language' => [
                    'label' => 'FORM EN',
                    'config' => [
                        'type' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        'items' => [
                            5 => [
                                'label' => 'FORM EN',
                                'value' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                                'group' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            ],
                            10 => [
                                'FORM EN',
                                'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            ],
                        ],
                        'itemGroups' => [
                            'group1' => 'FORM EN',
                        ],
                    ],
                ],
            ],
        ];

        self::assertSame(
            $expected,
            $this->subject->translateFormEngineFinisherOptions($input),
        );
    }

    #[Test]
    public function translateFormEditorDefinitionsTranslatesSelectOptionLabelsButKeepsSelectOptionValues(): void
    {
        $input = [
            'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
            'editors' => [
                100 => [
                    'propertyPath' => 'options.foo',
                    'selectOptions' => [
                        10 => [
                            'value' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            'label' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                        ],
                    ],
                ],
            ],
        ];

        $expected = [
            'label' => 'FORM EN',
            'editors' => [
                100 => [
                    'propertyPath' => 'options.foo',
                    'selectOptions' => [
                        10 => [
                            'value' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                            'label' => 'FORM EN',
                        ],
                    ],
                ],
            ],
        ];

        self::assertSame(
            $expected,
            $this->subject->translateFormEditorDefinitions($input),
        );
    }

    #[Test]
    public function translateFormEditorDefinitionsKeepsValuesOfLanguageSelectOptionsOfEmailFinishers(): void
    {
        $formConfiguration = Yaml::parseFile(
            GeneralUtility::getFileAbsFileName('EXT:form/Configuration/Form/Base/FormElements/Form.yaml')
        );

        $definitions = $this->subject->translateFormEditorDefinitions(
            $formConfiguration['prototypes']['standard']['formElementsDefinition']['Form']['formEditor'],
        );
        $languageSelectOptions = [];
        foreach ($definitions['propertyCollections']['finishers'] as $finisher) {
            foreach ($finisher['editors'] ?? [] as $editor) {
                if (($editor['propertyPath'] ?? '') === 'options.translation.language') {
                    $languageSelectOptions[$finisher['identifier']] = array_values($editor['selectOptions']);
                }
            }
        }

        $expected = [
            ['value' => '', 'label' => 'Auto'],
            ['value' => 'default', 'label' => 'EN'],
        ];
        self::assertSame(
            [
                'EmailToSender' => $expected,
                'EmailToReceiver' => $expected,
            ],
            $languageSelectOptions,
        );
    }

    #[Test]
    public function translateFormElementValueResolvesLabelForConcreteFormAndElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'some label',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier LABEL EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesLabelForConcreteFormAndElementWithEmptyLabel(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier LABEL EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueSkipsEmptyLabelWhenTranslateIfEmptyIsDisabled(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => false,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals('', $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesLabelForConcreteElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'some label',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals('form-element-identifier LABEL EN 1', $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesLabelByElementType(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'another-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'some label',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier LABEL EN 2';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesPropertyForConcreteFormAndElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];
        $formElementProperties = [
            'placeholder' => 'placeholder',
        ];

        $expected = 'form-element-identifier PLACEHOLDER EN';

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'properties' => $formElementProperties,
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['placeholder'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueKeepsPropertyIfNoTranslationExists(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'another-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];
        $formElementProperties = [
            'placeholder' => 'placeholder',
        ];

        $expected = 'placeholder';

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'properties' => $formElementProperties,
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['placeholder'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesDefaultValueForConcreteFormAndElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $expected = 'form-element-identifier DEFAULTVALUE EN';

        $formDefinition = new FormDefinition('test-form');
        $page = new Page('test-page');
        $formDefinition->addPage($page);
        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $page->addElement($formElement);
        $formElement->setOptions([
            'defaultValue' => 'some default value',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['defaultValue'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueKeepsDefaultValueIfNoTranslationExists(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'another-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $expected = 'some default value';

        $formDefinition = new FormDefinition('test-form');
        $page = new Page('test-page');
        $formDefinition->addPage($page);
        $formElement = new GenericFormElement($formElementIdentifier, 'Textarea');
        $page->addElement($formElement);
        $formElement->setOptions([
            'defaultValue' => 'some default value',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['defaultValue'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesDefaultValueForConcreteElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $expected = 'form-element-identifier DEFAULTVALUE EN 1';

        $formDefinition = new FormDefinition('test-form');
        $page = new Page('test-page');
        $formDefinition->addPage($page);
        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $page->addElement($formElement);
        $formElement->setOptions([
            'defaultValue' => 'some default value',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['defaultValue'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesDefaultValueByElementType(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'another-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $expected = 'form-element-identifier DEFAULTVALUE EN 2';

        $formDefinition = new FormDefinition('test-form');
        $page = new Page('test-page');
        $formDefinition->addPage($page);
        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $page->addElement($formElement);
        $formElement->setOptions([
            'defaultValue' => 'some default value',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['defaultValue'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesRenderingOptionForConcreteFormAndSectionElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier-page';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'nextButtonLabel' => 'next button label',
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new Page($formElementIdentifier);
        $formElement->setOptions([
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier nextButtonLabel EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['nextButtonLabel'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesOptionsForConcreteFormAndElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'options-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];
        $formElementProperties = [
            'options' => [
                'optionValue1' => 'optionLabel1',
                'optionValue2' => 'optionLabel2',
            ],
        ];

        $expected = [
            'optionValue1' => 'options-form-element-identifier option 1 EN',
            'optionValue2' => 'options-form-element-identifier option 2 EN',
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'properties' => $formElementProperties,
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['options'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueResolvesOptionsForConcreteElement(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $formElementIdentifier = 'options-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];
        $formElementProperties = [
            'options' => [
                'optionValue1' => 'optionLabel1',
                'optionValue2' => 'optionLabel2',
            ],
        ];

        $expected = [
            'optionValue1' => 'options-form-element-identifier option 1 EN',
            'optionValue2' => 'options-form-element-identifier option 2 EN',
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'properties' => $formElementProperties,
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['options'], $formRuntimeStub));
    }

    #[Test]
    public function translateFinisherOptionResolvesOptionForConcreteForm(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $finisherIdentifier = 'SaveToDatabaseFinisher';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $finisherRenderingOptions = [
            'translationFiles' => $textElementXlfPaths,
            'translatePropertyValueIfEmpty' => true,
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier SaveToDatabase subject EN';
        self::assertEquals($expected, $this->subject->translateFinisherOption($formRuntimeStub, $finisherIdentifier, 'subject', 'subject value', $finisherRenderingOptions));
    }

    #[Test]
    public function translateFinisherOptionResolvesOptionByFinisherType(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_text.xlf'];

        $formRuntimeIdentifier = 'another-form-runtime-identifier';
        $finisherIdentifier = 'SaveToDatabaseFinisher';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $finisherRenderingOptions = [
            'translationFiles' => $textElementXlfPaths,
            'translatePropertyValueIfEmpty' => true,
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'form-element-identifier SaveToDatabase subject EN 1';
        self::assertEquals($expected, $this->subject->translateFinisherOption($formRuntimeStub, $finisherIdentifier, 'subject', 'subject value', $finisherRenderingOptions));
    }

    #[Test]
    public function translateFormElementValueFallsBackToFormRuntimeTranslationFiles(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];

        $formRuntimeIdentifier = 'my-form-runtime-identifier';
        $formElementIdentifier = 'my-form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'some label',
            'renderingOptions' => [],
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'my-form-runtime-identifier my-form-element-identifier LABEL EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function supportsArgumentsForFormElementValueTranslations(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];

        $formRuntime = self::createStub(FormRuntime::class);
        $formRuntime->method('getIdentifier')->willReturn('my-form-runtime-identifier');
        $formRuntime->method('getRenderingOptions')->willReturn([
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ]);

        $element = self::createStub(RootRenderableInterface::class);
        $element->method('getIdentifier')->willReturn('my-form-element-with-translation-arguments');
        $element->method('getType')->willReturn(RootRenderableInterface::class);
        $element->method('getLabel')->willReturn('See %s or %s');
        $element->method('getRenderingOptions')->willReturn([
            'translation' => [
                'arguments' => [
                    'label' => [
                        'this',
                        'that',
                    ],
                ],
            ],
        ]);

        $result = $this->subject->translateFormElementValue($element, ['label'], $formRuntime);
        self::assertEquals('See this or that', $result);
    }

    #[Test]
    public function translateFinisherOptionFallsBackToFormRuntimeTranslationFiles(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];

        $formRuntimeIdentifier = 'my-form-runtime-identifier';
        $finisherIdentifier = 'SaveToDatabaseFinisher';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        $expected = 'my-form-runtime-identifier form-element-identifier SaveToDatabase subject EN';
        self::assertEquals($expected, $this->subject->translateFinisherOption($formRuntimeStub, $finisherIdentifier, 'subject', 'subject value'));
    }

    #[Test]
    public function translateFinisherOptionSkipsTranslationIfTranslationShouldBeSkipped(): void
    {
        $finisherRenderingOptions = [
            'propertiesExcludedFromTranslation' => [
                'subject',
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        self::assertSame(
            'subject value',
            $this->subject->translateFinisherOption($formRuntimeStub, 'SaveToDatabaseFinisher', 'subject', 'subject value', $finisherRenderingOptions)
        );
    }

    #[Test]
    public function supportsArgumentsForFinisherOptionTranslations(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];

        $formRuntime = self::createStub(FormRuntime::class);
        $formRuntime->method('getIdentifier')->willReturn('my-form-runtime-identifier');
        $formRuntime->method('getRenderingOptions')->willReturn([
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ]);
        $renderingOptions = [
            'arguments' => [
                'subject' => [
                    'awesome',
                ],
            ],
        ];

        $result = $this->subject->translateFinisherOption($formRuntime, 'EmailToReceiverWithTranslationArguments', 'subject', 'My %s subject', $renderingOptions);
        self::assertEquals('My awesome subject', $result);
    }

    #[Test]
    public function translateFormElementValueResolvesLabelFromAdditionalTranslationFile(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_form.xlf'];
        $textElementXlfPaths = [
            10 => 'EXT:form_labels/Resources/Private/Language/locallang_text.xlf',
            20 => 'EXT:form_labels/Resources/Private/Language/locallang_additional_text.xlf',
        ];

        $formRuntimeIdentifier = 'form-runtime-identifier';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formElementRenderingOptions = [
            'translation' => [
                'translationFiles' => $textElementXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $expected = 'form-element-identifier ADDITIONAL LABEL EN';

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'some label',
            'renderingOptions' => $formElementRenderingOptions,
        ]);

        $formRuntimeStub = self::createStub(FormRuntime::class);
        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);

        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementResolvesWithContentElementUidSuffix(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_01.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'submitButtonLabel' => '',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
        ]);

        $expected = 'form-runtime-identifier-42 submitButtonLabel EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formRuntimeStub, ['submitButtonLabel'], $formRuntimeStub));

        $expected = 'form-runtime-identifier-42 form-element-identifierlabel EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementResolvesWithOriginalIdentifier(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_02.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'submitButtonLabel' => '',
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
        ]);

        $expected = 'form-runtime-identifier submitButtonLabel EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formRuntimeStub, ['submitButtonLabel'], $formRuntimeStub));

        $expected = 'form-runtime-identifier form-element-identifierlabel EN';
        self::assertEquals($expected, $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementErrorResolvesWithContentElementUidSuffix(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_01.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
            'properties' => [],
        ]);

        $expected = 'form-runtime-identifier-42 error 123 EN';
        self::assertEquals($expected, $this->subject->translateFormElementError($formRuntimeStub, 123, [], 'default value', $formRuntimeStub));

        $expected = 'form-runtime-identifier-42 form-element-identifier error 123 EN';
        self::assertEquals($expected, $this->subject->translateFormElementError($formElement, 123, [], 'default value', $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementErrorResolvesWithOriginalIdentifier(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_02.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
            'properties' => [],
        ]);

        $expected = 'form-runtime-identifier error 123 EN';
        self::assertEquals($expected, $this->subject->translateFormElementError($formRuntimeStub, 123, [], 'default value', $formRuntimeStub));

        $expected = 'form-runtime-identifier form-element-identifier error 123 EN';
        self::assertEquals($expected, $this->subject->translateFormElementError($formElement, 123, [], 'default value', $formRuntimeStub));
    }

    #[Test]
    public function translateFinisherOptionResolvesWithContentElementUidSuffix(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_01.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';

        $formRuntimeRenderingOptions = [
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $expected = 'form-runtime-identifier-42 FooFinisher test EN';
        self::assertEquals($expected, $this->subject->translateFinisherOption($formRuntimeStub, 'Foo', 'test', 'value', []));
    }

    #[Test]
    public function translateFinisherOptionResolvesWithOriginalIdentifier(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_ceuid_suffix_02.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';

        $formRuntimeRenderingOptions = [
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $expected = 'form-runtime-identifier FooFinisher test EN';
        self::assertEquals($expected, $this->subject->translateFinisherOption($formRuntimeStub, 'Foo', 'test', 'value', []));
    }

    #[Test]
    public function translateFormElementErrorHandlesEmptyTranslatedValues(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_empty_values.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => '',
            'properties' => [],
        ]);

        self::assertEquals('0', $this->subject->translateFormElementError($formElement, 123, [], 'default value', $formRuntimeStub));
        self::assertEquals('default value', $this->subject->translateFormElementError($formElement, 124, [], 'default value', $formRuntimeStub));
    }

    #[Test]
    public function translateFormElementValueHandlesEmptyTranslatedValues(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_empty_values.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';
        $formElementIdentifier = 'form-element-identifier';

        $formRuntimeRenderingOptions = [
            'submitButtonLabel' => '',
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        $formElement = new GenericFormElement($formElementIdentifier, 'Text');
        $formElement->setOptions([
            'label' => 'test',
        ]);

        self::assertEquals('0', $this->subject->translateFormElementValue($formRuntimeStub, ['submitButtonLabel'], $formRuntimeStub));
        self::assertEquals('test', $this->subject->translateFormElementValue($formElement, ['label'], $formRuntimeStub));
    }

    #[Test]
    public function translateFinisherOptionHandlesEmptyTranslatedValues(): void
    {
        $formRuntimeXlfPaths = ['EXT:form_labels/Resources/Private/Language/locallang_empty_values.xlf'];

        $formRuntimeIdentifier = 'form-runtime-identifier-42';

        $formRuntimeRenderingOptions = [
            '_originalIdentifier' => 'form-runtime-identifier',
            'translation' => [
                'translationFiles' => $formRuntimeXlfPaths,
                'translatePropertyValueIfEmpty' => true,
            ],
        ];

        $formRuntimeStub = self::createStub(FormRuntime::class);

        $formRuntimeStub->method('getIdentifier')->willReturn($formRuntimeIdentifier);
        $formRuntimeStub->method('getRenderingOptions')->willReturn($formRuntimeRenderingOptions);
        $formRuntimeStub->method('getType')->willReturn('Form');

        self::assertEquals('0', $this->subject->translateFinisherOption($formRuntimeStub, 'Foo', 'test1', 'value', []));
        self::assertEquals('value', $this->subject->translateFinisherOption($formRuntimeStub, 'Foo', 'test2', 'value', []));
    }

    #[Test]
    public function translateValuesRecursiveDoesNotTranslateInvalidDomainFormat(): void
    {
        $input = [
            'value' => 'a.b:c',
        ];
        $expected = [
            'value' => 'a.b:c',
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive($input));
    }

    #[Test]
    public function translateValuesRecursiveLeavesValuesWithUnknownDomainUntouched(): void
    {
        $input = [
            'host' => 'example.com:8080',
            'label' => 'no_such_extension.messages:some.key',
        ];
        self::assertEquals($input, $this->subject->translateValuesRecursive($input));
    }

    #[Test]
    public function translateToAllBackendLanguagesTranslatesDomainReference(): void
    {
        $result = $this->subject->translateToAllBackendLanguages('form_labels.form:element.Page.renderingOptions.nextButtonLabel');
        self::assertSame('FORM EN', $result['en']);
    }

    #[Test]
    #[IgnoreDeprecations]
    public function translateToAllBackendLanguagesTranslatesNakedKeyWithDeprecatedTranslationFiles(): void
    {
        $this->expectUserDeprecationMessageMatches('/"translationFiles" .* is deprecated/');
        $result = $this->subject->translateToAllBackendLanguages(
            'formEditor.formElementGroups.input.label',
            null,
            [20 => 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf']
        );
        self::assertSame('Basic elements', $result['en']);
    }

    #[Test]
    #[IgnoreDeprecations]
    public function translateValuesRecursiveFallsBackToFormDatabaseLabelsForNakedKeysWithoutTranslationFiles(): void
    {
        $this->expectUserDeprecationMessageMatches('/naked translation key "formEditor\.formElementGroups\.input\.label" .* is deprecated/');
        $input = [
            'label' => 'formEditor.formElementGroups.input.label',
            'value' => 'default',
        ];
        $expected = [
            'label' => 'Basic elements',
            'value' => 'default',
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive($input));
    }

    #[Test]
    public function translateValuesRecursiveLeavesValuesUntouchedThatAreNoLabelOfFormDatabaseLabels(): void
    {
        $input = [
            'value' => 'default',
            'templateName' => 'Inspector-TextEditor',
            'empty' => '',
        ];
        self::assertEquals($input, $this->subject->translateValuesRecursive($input));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function translateToAllBackendLanguagesFallsBackToFormDatabaseLabelsForNakedKeyWithoutTranslationFiles(): void
    {
        $this->expectUserDeprecationMessageMatches('/naked translation key "formEditor\.formElementGroups\.input\.label" .* is deprecated/');
        $result = $this->subject->translateToAllBackendLanguages('formEditor.formElementGroups.input.label');
        self::assertSame('Basic elements', $result['en']);
    }

    #[Test]
    public function translateValuesRecursiveTranslatesExtensionPathReferences(): void
    {
        $input = [
            'label' => 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf:element.Page.renderingOptions.nextButtonLabel',
            'templatePath' => 'EXT:form/Resources/Private/Backend/Templates/FormEditor/Yaml/NewForms/BlankForm.yaml',
        ];
        $expected = [
            'label' => 'FORM EN',
            'templatePath' => 'EXT:form/Resources/Private/Backend/Templates/FormEditor/Yaml/NewForms/BlankForm.yaml',
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive($input));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function translateValuesRecursiveTranslatesNakedKeysWithDeprecatedTranslationFiles(): void
    {
        $this->expectUserDeprecationMessageMatches('/"translationFiles" .* is deprecated/');
        $xlfPaths = [
            10 => 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf',
            100 => 'EXT:form_labels/Resources/Private/Language/locallang_form_overrides.xlf',
        ];
        $input = [
            'Stan' => [
                'Steve' => 'Roger',
            ],
            [
                'Francine' => [
                    'Klaus' => 'element.Page.renderingOptions.nextButtonLabel',
                    'Lisa' => 'form-runtime-identifier.element.form-element-identifier.properties.label',
                    'Roger' => 'form_labels.form:element.Page.renderingOptions.nextButtonLabel',
                ],
            ],
        ];
        $expected = [
            'Stan' => [
                'Steve' => 'Roger',
            ],
            [
                'Francine' => [
                    'Klaus' => 'FORM EN OVERRIDE',
                    'Lisa' => 'form-runtime-identifier form-element-identifier LABEL EN',
                    'Roger' => 'FORM EN',
                ],
            ],
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive($input, $xlfPaths));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function translateValuesRecursiveFallsBackToFormDatabaseLabelsWithDeprecatedTranslationFiles(): void
    {
        $this->expectUserDeprecationMessageMatches('/"translationFiles" .* is deprecated/');
        $input = [
            'label' => 'formEditor.formElementGroups.input.label',
        ];
        $expected = [
            'label' => 'Basic elements',
        ];
        self::assertEquals($expected, $this->subject->translateValuesRecursive(
            $input,
            [20 => 'EXT:form_labels/Resources/Private/Language/locallang_form.xlf']
        ));
    }
}
