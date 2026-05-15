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

namespace TYPO3\CMS\Form\Service;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Localization\TranslationDomainMapper;
use TYPO3\CMS\Core\Localization\TranslationDomainResolver;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\Exception\MissingArrayPathException;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Translation\FormTranslationKeychainBuilder;

/**
 * Advanced translations
 * This class is subjected to change.
 * **Do NOT subclass**
 *
 * Scope: frontend / backend
 * @internal
 */
#[Autoconfigure(public: true)]
class TranslationService
{
    private const FORM_DATABASE_LABELS = 'EXT:form/Resources/Private/Language/Database.xlf';

    public function __construct(
        protected readonly LanguageServiceFactory $languageServiceFactory,
        protected readonly Locales $locales,
        protected readonly FormTranslationKeychainBuilder $keychainBuilder,
        protected readonly TranslationDomainResolver $translationDomainResolver,
        protected readonly TranslationDomainMapper $translationDomainMapper,
    ) {}

    /**
     * Returns the localized label of the LOCAL_LANG key, $key.
     *
     * Accepts full translation references:
     * - LLL:EXT:form/Resources/Private/Language/locallang.xlf:myKey
     * - EXT:form/Resources/Private/Language/locallang.xlf:myKey
     * - form.database:myKey (domain-based)
     *
     * @param mixed $key The translation key or full reference.
     * @param array|null $arguments the arguments of the extension, being passed over to vsprintf
     * @param string|null $locallangPathAndFilename Optional file/domain prefix prepended to $key.
     * @param mixed $defaultValue
     * @return mixed The value from LOCAL_LANG or $defaultValue if no translation was found.
     * @internal
     */
    public function translate(
        $key,
        ?array $arguments = null,
        ?string $locallangPathAndFilename = null,
        Locale|string|null $locale = null,
        $defaultValue = ''
    ) {
        $reference = (string)$key;

        if ($locallangPathAndFilename) {
            $reference = $locallangPathAndFilename . ':' . $reference;
        }

        $request = $this->getRequest();
        $languageService = $this->createLanguageService($locale, $request);

        if ($request) {
            $fileRef = $this->extractFileReferenceFromKey($reference);
            if ($fileRef !== '') {
                $this->applyTypoScriptOverrides($languageService, $fileRef, $request);
            }
        }

        $value = $languageService->label($reference, $arguments ?? []);
        return $value ?? $defaultValue;
    }

    /**
     * Translate a single value.
     *
     * String values that are translation references are translated:
     * - LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key
     * - EXT:my_ext/Resources/Private/Language/locallang.xlf:key
     * - domain:key (domain-based syntax, e.g. form.database:someKey)
     *
     * Other values are looked up as naked keys in the deprecated $translationFiles and in
     * EXT:form/Resources/Private/Language/Database.xlf. A naked key found in Database.xlf
     * triggers a deprecation. Values found nowhere (file paths, CSS classes, identifiers)
     * are left untouched.
     *
     * @param array<int, string> $translationFiles Deprecated since v15, will be removed in v16
     * @internal
     */
    public function translateSingleValue(mixed $value, array $translationFiles = []): mixed
    {
        return $this->translateSingleValueWithFiles($value, $this->prepareLegacyTranslationFiles($translationFiles));
    }

    /**
     * @param list<string> $translationFiles
     */
    private function translateSingleValueWithFiles(mixed $value, array $translationFiles): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        if ($this->isTranslationReference($value)) {
            return $this->translate($value, null, null, null, $value);
        }
        return $this->translateNakedKey($value, $translationFiles) ?? $value;
    }

    /**
     * Recursively translate values.
     *
     * Values are translated as described in translateSingleValue().
     *
     * @param array<int, string> $translationFiles Deprecated since v15, will be removed in v16
     * @return array the modified array
     * @internal
     */
    public function translateValuesRecursive(array $array, array $translationFiles = []): array
    {
        return $this->translateValuesRecursiveWithFiles($array, $this->prepareLegacyTranslationFiles($translationFiles));
    }

    /**
     * @param list<string> $translationFiles
     */
    private function translateValuesRecursiveWithFiles(array $array, array $translationFiles): array
    {
        $result = $array;
        foreach ($result as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->translateValuesRecursiveWithFiles($value, $translationFiles);
            } else {
                $result[$key] = $this->translateSingleValueWithFiles($value, $translationFiles);
            }
        }
        return $result;
    }

    /**
     * Recursively translate form editor definitions.
     *
     * Works like translateValuesRecursive(), but keeps the values of select
     * options untranslated. These are technical values which are stored in
     * form definitions, only their labels are meant to be translated.
     *
     * @param array $formEditorDefinitions The form editor definitions to be translated
     * @param array<int, string> $translationFiles Deprecated since v15, will be removed in v16
     * @return array The translated form editor definitions
     * @internal
     */
    public function translateFormEditorDefinitions(array $formEditorDefinitions, array $translationFiles = []): array
    {
        return $this->translateFormEditorDefinitionsWithFiles($formEditorDefinitions, $this->prepareLegacyTranslationFiles($translationFiles));
    }

    /**
     * @param list<string> $translationFiles
     */
    private function translateFormEditorDefinitionsWithFiles(array $formEditorDefinitions, array $translationFiles): array
    {
        $result = $formEditorDefinitions;

        foreach ($result as $key => $value) {
            if (!is_array($value)) {
                $result[$key] = $this->translateSingleValueWithFiles($value, $translationFiles);
                continue;
            }
            if ($key !== 'selectOptions') {
                $result[$key] = $this->translateFormEditorDefinitionsWithFiles($value, $translationFiles);
                continue;
            }
            foreach ($value as $optionKey => $option) {
                if (!is_array($option)) {
                    continue;
                }
                $optionValue = $option['value'] ?? null;
                $option = $this->translateFormEditorDefinitionsWithFiles($option, $translationFiles);
                if ($optionValue !== null) {
                    $option['value'] = $optionValue;
                }
                $result[$key][$optionKey] = $option;
            }
        }

        return $result;
    }

    /**
     * Translate finisher options rendered as FormEngine elements.
     *
     * Performs translation of all suitable finisher options being rendered as FormEngine
     * elements. Rendering of those elements happens in FlexForm overrides.
     *
     * Since only a subset of FormEngine config can be translated in a meaningful way,
     * the element config cannot be just traversed and translated. It's rather required
     * to check each config path against a list of translatable config paths. This list
     * consists of the following configs:
     *
     * - Element label
     * - Element description
     * - Element placeholder (config.placeholder)
     * - Element title (used in sections, e.g. recipients in email finishers)
     * - Labels of element items (used for multi-value elements, e.g. checkboxes or select elements)
     * - Labels of item groups (config.itemGroups, used for select elements)
     *
     * @param array<string, array<string, mixed>> $elements Elements and their appropriate FormEngine config to be translated
     * @param array<int, string> $translationFiles Deprecated since v15, will be removed in v16
     * @return array<string, array<string, mixed>> Translated elements
     * @internal
     */
    public function translateFormEngineFinisherOptions(array $elements, array $translationFiles = []): array
    {
        $translationFiles = $this->prepareLegacyTranslationFiles($translationFiles);
        $translatableConfigPaths = [
            // Element label, including labels of associative items
            '/\.label$/',
            '/\.description$/',
            '/\.config\.placeholder$/',
            // Element title (used in sections)
            '/\.title$/',
            // Element items (checkboxes, single select, multi select)
            '/\.items\.\d+\.0$/',
            // Labels of item groups (select elements)
            '/\.config\.itemGroups\.[^.]+$/',
        ];

        $flattenedConfig = ArrayUtility::flattenPlain($elements);
        $result = $elements;

        foreach ($flattenedConfig as $path => $value) {
            foreach ($translatableConfigPaths as $pattern) {
                if (preg_match($pattern, $path) === 1) {
                    $translatedValue = $this->translateSingleValueWithFiles($value, $translationFiles);
                    $result = ArrayUtility::setValueByPath($result, $path, $translatedValue, '.');
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * @param list<string> $translationFiles
     */
    private function translateWithLegacyTranslationFiles(
        string $key,
        array $translationFiles,
        ?array $arguments = null,
        Locale|string|null $locale = null
    ): ?string {
        foreach ($translationFiles as $translationFile) {
            $translatedValue = $this->translate($key, $arguments, $translationFile, $locale);
            if (!empty($translatedValue)) {
                return (string)$translatedValue;
            }
        }
        return null;
    }

    /**
     * @param list<string> $translationFiles
     */
    private function translateNakedKey(
        string $key,
        array $translationFiles,
        ?array $arguments = null,
        Locale|string|null $locale = null
    ): ?string {
        if ($key === '') {
            return null;
        }
        $translatedValue = $this->translateWithLegacyTranslationFiles($key, $translationFiles, $arguments, $locale);
        if ($translatedValue !== null) {
            return $translatedValue;
        }
        // Naked keys of the former core configuration consist of dot-separated segments,
        // other values like "default" are kept even if Database.xlf has a label of that name
        if (preg_match('/^[\w-]+(\.[\w-]+)+$/', $key) !== 1) {
            return null;
        }
        $translatedValue = $this->translateWithLegacyTranslationFiles($key, [self::FORM_DATABASE_LABELS], $arguments, $locale);
        if ($translatedValue !== null) {
            trigger_error(
                'Using the naked translation key "' . $key . '" in the backend form configuration is deprecated'
                . ' since TYPO3 v15 and will stop working in TYPO3 v16. Use the translation reference'
                . ' "form.database:' . $key . '" instead.',
                E_USER_DEPRECATED
            );
        }
        return $translatedValue;
    }

    /**
     * @param array<int, string> $translationFiles
     * @return list<string>
     */
    private function prepareLegacyTranslationFiles(array $translationFiles): array
    {
        if ($translationFiles === []) {
            return [];
        }
        trigger_error(
            'Configuring "translationFiles" for the form editor, the form manager or the form engine is deprecated'
            . ' since TYPO3 v15 and will stop working in TYPO3 v16. Use translation references like'
            . ' "LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key" or "my_ext.messages:key" in the form'
            . ' configuration instead. Configured translation files: ' . implode(', ', $translationFiles),
            E_USER_DEPRECATED
        );
        return array_values($this->sortArrayWithIntegerKeysDescending($translationFiles));
    }

    /**
     * Determines whether a string value is a translation reference:
     * - LLL:EXT:extension/path/file.xlf:key
     * - EXT:extension/path/file.xlf:key
     * - domain.name:translationKey, where the domain resolves to a label file
     */
    private function isTranslationReference(string $value): bool
    {
        if (str_starts_with($value, 'LLL:')) {
            return true;
        }
        if (PathUtility::isExtensionPath($value)) {
            return preg_match('/^EXT:[^:]+\.xlf:./', $value) === 1;
        }
        if (!str_contains($value, ':')) {
            return false;
        }
        [$domain] = explode(':', $value, 2);
        return $this->translationDomainResolver->isValidDomainName($domain)
            && $this->translationDomainMapper->mapDomainToFileName($domain) !== $domain;
    }

    /**
     * @param array<int, string> $translationFiles Deprecated since v15, will be removed in v16
     * @return array the modified array
     * @internal
     */
    public function translateToAllBackendLanguages(
        string $key,
        ?array $arguments = null,
        array $translationFiles = []
    ): array {
        $result = [];
        $isTranslationReference = $this->isTranslationReference($key);
        $translationFiles = $isTranslationReference ? [] : $this->prepareLegacyTranslationFiles($translationFiles);

        foreach ($this->locales->getActiveLanguages() as $language) {
            $result[$language] = $isTranslationReference
                ? $this->translate($key, $arguments, null, $language, $key)
                : ($this->translateNakedKey($key, $translationFiles, $arguments, $language) ?? $key);
        }

        return $result;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function translateFinisherOption(
        FormRuntime $formRuntime,
        string $finisherIdentifier,
        string $optionKey,
        string $optionValue,
        array $renderingOptions = []
    ): string {
        if (empty($finisherIdentifier)) {
            throw new \InvalidArgumentException('The argument "finisherIdentifier" is empty', 1476216059);
        }
        if (empty($optionKey)) {
            throw new \InvalidArgumentException('The argument "optionKey" is empty', 1476216060);
        }

        if (in_array($optionKey, $renderingOptions['propertiesExcludedFromTranslation'] ?? [], true)) {
            return $optionValue;
        }

        $finisherIdentifier = preg_replace('/Finisher$/', '', $finisherIdentifier);
        $translationFiles = $renderingOptions['translationFiles'] ?? [];
        if (empty($translationFiles)) {
            $translationFiles = $formRuntime->getRenderingOptions()['translation']['translationFiles'];
        }

        $translationFiles = $this->sortArrayWithIntegerKeysDescending($translationFiles);

        if (isset($renderingOptions['translatePropertyValueIfEmpty'])) {
            $translatePropertyValueIfEmpty = (bool)$renderingOptions['translatePropertyValueIfEmpty'];
        } else {
            $translatePropertyValueIfEmpty = true;
        }

        if (empty($optionValue) && !$translatePropertyValueIfEmpty) {
            return $optionValue;
        }

        $locale = null;
        if (isset($renderingOptions['language'])) {
            $locale = $renderingOptions['language'];
        }

        try {
            $arguments = ArrayUtility::getValueByPath($renderingOptions['arguments'] ?? [], $optionKey, '.');
        } catch (MissingArrayPathException $e) {
            $arguments = [];
        }

        $originalFormIdentifier = null;
        if (isset($formRuntime->getRenderingOptions()['_originalIdentifier'])) {
            $originalFormIdentifier = $formRuntime->getRenderingOptions()['_originalIdentifier'];
        }

        $translationKeyChain = $this->keychainBuilder->buildForFinisherOption(
            $translationFiles,
            $formRuntime->getIdentifier(),
            $finisherIdentifier,
            $optionKey,
            $originalFormIdentifier
        );

        $translatedValue = $this->processTranslationChain($translationKeyChain, $locale, $arguments);
        $translatedValue = $this->isEmptyTranslatedValue($translatedValue) ? $optionValue : $translatedValue;

        return $translatedValue;
    }

    /**
     * @throws \InvalidArgumentException
     * @internal
     */
    public function translateFormElementValue(
        RootRenderableInterface $element,
        array $propertyParts,
        FormRuntime $formRuntime,
        Locale|string|null $locale = null,
    ): array|string|null {
        if (empty($propertyParts)) {
            throw new \InvalidArgumentException('The argument "propertyParts" is empty', 1476216007);
        }

        $propertyType = 'properties';
        $property = implode('.', $propertyParts);
        $renderingOptions = $element->getRenderingOptions();

        if ($property === 'label') {
            $defaultValue = $element->getLabel();
        } elseif ($property === 'defaultValue' && $element instanceof FormElementInterface) {
            $defaultValue = $element->getDefaultValue();
        } else {
            if ($element instanceof FormElementInterface) {
                try {
                    $defaultValue = ArrayUtility::getValueByPath($element->getProperties(), $propertyParts, '.');
                } catch (MissingArrayPathException $exception) {
                    $defaultValue = null;
                }
            } else {
                $propertyType = 'renderingOptions';
                try {
                    $defaultValue = ArrayUtility::getValueByPath($renderingOptions, $propertyParts, '.');
                } catch (MissingArrayPathException $exception) {
                    $defaultValue = null;
                }
            }
        }

        if (isset($renderingOptions['translation']['translatePropertyValueIfEmpty'])) {
            $translatePropertyValueIfEmpty = $renderingOptions['translation']['translatePropertyValueIfEmpty'];
        } else {
            $translatePropertyValueIfEmpty = true;
        }

        if ($this->isEmptyTranslatedValue($defaultValue) && !$translatePropertyValueIfEmpty) {
            return $defaultValue;
        }

        $defaultValue = $this->isEmptyTranslatedValue($defaultValue) ? '' : $defaultValue;
        $translationFiles = $renderingOptions['translation']['translationFiles'] ?? [];
        if (empty($translationFiles)) {
            $translationFiles = $formRuntime->getRenderingOptions()['translation']['translationFiles'];
        }

        $translationFiles = $this->sortArrayWithIntegerKeysDescending($translationFiles);

        if (!$locale && isset($renderingOptions['translation']['language'])) {
            $locale = $renderingOptions['translation']['language'];
        }

        try {
            $arguments = ArrayUtility::getValueByPath($renderingOptions['translation']['arguments'] ?? [], $propertyParts, '.');
        } catch (MissingArrayPathException $e) {
            $arguments = [];
        }

        $originalFormIdentifier = null;
        if (isset($formRuntime->getRenderingOptions()['_originalIdentifier'])) {
            $originalFormIdentifier = $formRuntime->getRenderingOptions()['_originalIdentifier'];
        }

        $elementIsFormRuntime = $element instanceof FormRuntime;
        $elementIdentifier = $element->getIdentifier();
        $elementType = $element->getType();

        if ($property === 'options' && is_array($defaultValue)) {
            foreach ($defaultValue as $optionValue => &$optionLabel) {
                if ($elementIsFormRuntime) {
                    $translationKeyChain = $this->keychainBuilder->buildForFormRuntimeOption(
                        $translationFiles,
                        $formRuntime->getIdentifier(),
                        $elementIdentifier,
                        $elementType,
                        $propertyType,
                        $property,
                        $optionValue,
                        $originalFormIdentifier
                    );
                } else {
                    $translationKeyChain = $this->keychainBuilder->buildForElementOption(
                        $translationFiles,
                        $formRuntime->getIdentifier(),
                        $elementIdentifier,
                        $elementType,
                        $propertyType,
                        $property,
                        $optionValue,
                        $originalFormIdentifier
                    );
                }

                $translatedValue = $this->processTranslationChain($translationKeyChain, $locale, $arguments);
                $optionLabel = $this->isEmptyTranslatedValue($translatedValue) ? $optionLabel : $translatedValue;
            }
            $translatedValue = $defaultValue;
        } elseif ($property === 'fluidAdditionalAttributes') {
            // "fluidAdditionalAttributes" is a globally available property and is used across all built-in
            // form templates. However, it's not necessarily defined in the form configuration. This can lead to
            // an empty string as default value, which is invalid. This check makes sure that an array is returned
            // even if the property is not defined.
            if (!is_array($defaultValue)) {
                $defaultValue = [];
            }
            foreach ($defaultValue as $propertyName => &$propertyValue) {
                if ($elementIsFormRuntime) {
                    $translationKeyChain = $this->keychainBuilder->buildForFormRuntimeProperty(
                        $translationFiles,
                        $formRuntime->getIdentifier(),
                        $elementIdentifier,
                        $elementType,
                        $propertyType,
                        $propertyName,
                        $originalFormIdentifier
                    );
                } else {
                    $translationKeyChain = $this->keychainBuilder->buildForElementProperty(
                        $translationFiles,
                        $formRuntime->getIdentifier(),
                        $elementIdentifier,
                        $elementType,
                        $propertyType,
                        $propertyName,
                        $originalFormIdentifier
                    );
                }

                $translatedValue = $this->processTranslationChain($translationKeyChain, $locale, $arguments);
                $propertyValue = $this->isEmptyTranslatedValue($translatedValue) ? $propertyValue : $translatedValue;
            }
            $translatedValue = $defaultValue;
        } else {
            if ($elementIsFormRuntime) {
                $translationKeyChain = $this->keychainBuilder->buildForFormRuntimeProperty(
                    $translationFiles,
                    $formRuntime->getIdentifier(),
                    $elementIdentifier,
                    $elementType,
                    $propertyType,
                    $property,
                    $originalFormIdentifier
                );
            } else {
                $translationKeyChain = $this->keychainBuilder->buildForElementProperty(
                    $translationFiles,
                    $formRuntime->getIdentifier(),
                    $elementIdentifier,
                    $elementType,
                    $propertyType,
                    $property,
                    $originalFormIdentifier
                );
            }

            $translatedValue = $this->processTranslationChain($translationKeyChain, $locale, $arguments);
            $translatedValue = $this->isEmptyTranslatedValue($translatedValue) ? $defaultValue : $translatedValue;
        }

        return $translatedValue;
    }

    /**
     * @throws \InvalidArgumentException
     * @internal
     */
    public function translateFormElementError(
        RootRenderableInterface $element,
        int $code,
        array $arguments,
        string $defaultValue,
        FormRuntime $formRuntime
    ): string {
        if (empty($code)) {
            throw new \InvalidArgumentException('The argument "code" is empty', 1489272978);
        }

        if ($element instanceof FormElementInterface) {
            $validationErrors = $element->getProperties()['validationErrorMessages'] ?? null;
            if (is_array($validationErrors)) {
                foreach ($validationErrors as $validationError) {
                    if ((int)$validationError['code'] === $code) {
                        return sprintf($validationError['message'], ...$arguments);
                    }
                }
            }
        }

        $renderingOptions = $element->getRenderingOptions();
        $translationFiles = $renderingOptions['translation']['translationFiles'] ?? [];
        if (empty($translationFiles)) {
            $translationFiles = $formRuntime->getRenderingOptions()['translation']['translationFiles'];
        }

        $translationFiles = $this->sortArrayWithIntegerKeysDescending($translationFiles);

        $locale = null;
        if (isset($renderingOptions['language'])) {
            $locale = $renderingOptions['language'];
        }

        $originalFormIdentifier = null;
        if (isset($formRuntime->getRenderingOptions()['_originalIdentifier'])) {
            $originalFormIdentifier = $formRuntime->getRenderingOptions()['_originalIdentifier'];
        }

        if ($element instanceof FormRuntime) {
            $translationKeyChain = $this->keychainBuilder->buildForFormRuntimeValidationError(
                $translationFiles,
                $formRuntime->getIdentifier(),
                $element->getIdentifier(),
                $code,
                $originalFormIdentifier
            );
        } else {
            $translationKeyChain = $this->keychainBuilder->buildForValidationError(
                $translationFiles,
                $formRuntime->getIdentifier(),
                $element->getIdentifier(),
                $code,
                $originalFormIdentifier
            );
        }

        $translatedValue = $this->processTranslationChain($translationKeyChain, $locale, $arguments);
        $translatedValue = $this->isEmptyTranslatedValue($translatedValue) ? $defaultValue : $translatedValue;
        return $translatedValue;
    }

    /**
     * @return string|\Stringable|null
     */
    protected function processTranslationChain(
        array $translationKeyChain,
        Locale|string|null $locale = null,
        ?array $arguments = null
    ) {
        $request = $this->getRequest();
        $languageService = $this->createLanguageService($locale, $request);
        $appliedOverridesForFiles = [];

        foreach ($translationKeyChain as $translationKey) {
            if ($request) {
                $fileRef = $this->extractFileReferenceFromKey($translationKey);
                if ($fileRef !== '' && !isset($appliedOverridesForFiles[$fileRef])) {
                    $this->applyTypoScriptOverrides($languageService, $fileRef, $request);
                    $appliedOverridesForFiles[$fileRef] = true;
                }
            }
            $translatedValue = $languageService->label($translationKey, $arguments ?? []);
            if (!$this->isEmptyTranslatedValue($translatedValue)) {
                return $translatedValue;
            }
        }
        return null;
    }

    /**
     * If the array contains numerical keys only, sort it in descending order
     */
    protected function sortArrayWithIntegerKeysDescending(array $array): array
    {
        if (count(array_filter(array_keys($array), 'is_string')) === 0) {
            krsort($array);
        }
        return $array;
    }

    /**
     * Check if given translated value is considered "empty".
     *
     * A translated value is considered "empty" if it's either NULL or
     * an empty string. This helper method exists to perform a less strict
     * check than the native {@see empty()} function, because it is too
     * strict in terms of supported translated values. For example, the
     * value "0" is valid, whereas {@see empty()} would handle it as "empty"
     * and therefore invalid.
     */
    protected function isEmptyTranslatedValue(mixed $translatedValue): bool
    {
        if ($translatedValue === null) {
            return true;
        }

        if (is_string($translatedValue)) {
            return trim($translatedValue) === '';
        }

        if (is_bool($translatedValue)) {
            return !$translatedValue;
        }

        if (is_array($translatedValue)) {
            return $translatedValue === [];
        }

        return false;
    }

    /**
     * Creates a LanguageService for the given locale or the locale from the current request.
     * Returns a LanguageService (which implements TranslatorInterface) rather than the interface
     * directly, since TypoScript label overrides require LanguageService-specific methods.
     */
    private function createLanguageService(Locale|string|null $locale, ?ServerRequestInterface $request): LanguageService
    {
        if ($locale) {
            return $this->languageServiceFactory->create($locale);
        }
        return $this->languageServiceFactory->create($this->locales->createLocaleFromRequest($request));
    }

    /**
     * Applies TypoScript label overrides (plugin.tx_form._LOCAL_LANG) to the given language
     * service for the specified file reference, if a frontend TypoScript setup is present.
     */
    private function applyTypoScriptOverrides(LanguageService $languageService, string $fileRef, ServerRequestInterface $request): void
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        if ($typoScript instanceof FrontendTypoScript && $typoScript->hasSetup()) {
            $overrideLabels = $languageService->loadTypoScriptLabelsFromExtension('form', $typoScript);
            if ($overrideLabels !== []) {
                $languageService->overrideLabels($fileRef, $overrideLabels);
            }
        }
    }

    /**
     * Extracts the file reference (domain) part from a full translation key reference such as
     * 'EXT:my_ext/path/file.xlf:my.key' or 'LLL:EXT:my_ext/path/file.xlf:my.key'.
     * Returns an empty string when no file reference can be determined.
     */
    private function extractFileReferenceFromKey(string $key): string
    {
        $reference = str_starts_with($key, 'LLL:') ? substr($key, 4) : $key;
        $extensionPrefix = '';
        if (PathUtility::isExtensionPath($reference)) {
            $extensionPrefix = 'EXT:';
            $reference = substr($reference, 4);
        }
        $parts = explode(':', $reference, 2);
        return isset($parts[1]) ? $extensionPrefix . $parts[0] : '';
    }

    private function getRequest(): ?ServerRequestInterface
    {
        return $GLOBALS['TYPO3_REQUEST'] ?? null;
    }
}
