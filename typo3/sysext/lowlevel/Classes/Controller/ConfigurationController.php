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

namespace TYPO3\CMS\Lowlevel\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Lowlevel\ConfigurationModuleProvider\ProviderInterface;
use TYPO3\CMS\Lowlevel\ConfigurationModuleProvider\ProviderRegistry;

/**
 * View configuration arrays in the backend. This is the "Configuration" main module.
 *
 * @internal This class is a specific Backend controller implementation and is not part of the TYPO3's Core API.
 */
#[AsController]
final readonly class ConfigurationController
{
    public function __construct(
        private ProviderRegistry $configurationProviderRegistry,
        private UriBuilder $uriBuilder,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ComponentFactory $componentFactory,
    ) {}

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $languageService = $this->getLanguageService();

        $moduleData = $request->getAttribute('moduleData');
        $providers = $this->configurationProviderRegistry->getProviders();
        // Validate requested "tree"
        $moduleData->clean('tree', array_keys($providers));
        $selectedProviderIdentifier = $moduleData->get('tree');
        $selectedProvider = $this->configurationProviderRegistry->getProvider($selectedProviderIdentifier);
        $selectedProviderLabel = $selectedProvider->getLabel();
        $selectedProviderLabelHash = hash('xxh3', $selectedProviderLabel);
        $configurationArray = $selectedProvider->getConfiguration();

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($languageService->translate('title', 'lowlevel.modules.config'), $selectedProviderLabel);
        $this->addProviderDropDownToDocHeader($view, $this->configurationProviderRegistry->getGroupedProviders(), $selectedProvider);
        $view->getDocHeaderComponent()->setShortcutContext(
            'system_config',
            $selectedProvider->getLabel(),
            ['tree' => $selectedProviderIdentifier]
        );
        $view->assignMultiple([
            'tree' => $this->renderTree($configurationArray, $selectedProviderLabelHash),
            'treeName' => $selectedProviderLabel,
            'treeLabelHash' => $selectedProviderLabelHash,
        ]);

        return $view->renderResponse('Configuration');
    }

    /**
     * We're rendering the trees directly in PHP for two reasons:
     * * Performance of Fluid is not good enough when dealing with large trees like TCA
     * * It's a bit hard to deal with the object details in Fluid
     */
    private function renderTree(array|\ArrayObject $tree, string $labelHash, string $incomingIdentifier = ''): string
    {
        $html = '';
        if (!empty($incomingIdentifier)) {
            $html .= '<div'
                . ' class="treelist-collapse collapse"'
                . ' data-persist-collapse-state="true"'
                . ' data-persist-collapse-state-suffix="lowlevel-configuration-' . $labelHash . '"'
                . ' data-persist-collapse-state-if-state="shown"'
                . ' data-persist-collapse-state-not-if-search="true"'
                . ' id="collapse-list-' . $incomingIdentifier . '">';
        }

        $html .= '<ul class="treelist">';

        foreach ($tree as $key => $value) {
            $callableName = '';
            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            } elseif ($value instanceof \UnitEnum) {
                $value = $value->name;
            } elseif (is_callable($value, false, $callableName)) {
                $value = $callableName;
                if ($callableName === 'Closure::__invoke') {
                    $value .= ' (anonymous callback function: function() {})';
                }
            } elseif (is_object($value) && !$value instanceof \Traversable) {
                $value = (array)$value;
            }
            $isValueIterable = is_iterable($value);

            $html .= '<li>';
            $newIdentifier = '';
            if ($isValueIterable && !empty($value)) {
                $newIdentifier = hash('xxh3', $incomingIdentifier . $key);
                $html .= '
                    <typo3-backend-tree-node-toggle
                        class="treelist-control collapsed"
                        data-bs-toggle="collapse"
                        data-bs-target="#collapse-list-' . $newIdentifier . '"
                        aria-expanded="false">
                    </typo3-backend-tree-node-toggle>';
            }
            $html .= '<span class="treelist-group treelist-group-monospace">';
            $html .= '<span class="treelist-label">' . htmlspecialchars((string)$key) . '</span>';
            if (!$isValueIterable) {
                $html .= ' <span class="treelist-operator">=</span> <span class="treelist-value">' . htmlspecialchars((string)$value) . '</span>';
            }
            if ($isValueIterable && empty($value)) {
                $html .= ' <span class="treelist-operator">=</span>';
            }
            $html .= '</span>';
            if ($isValueIterable && !empty($value)) {
                $html .= $this->renderTree($value, $labelHash, $newIdentifier);
            }
            $html .= '</li>';
        }

        $html .= '</ul>';

        if (!empty($incomingIdentifier)) {
            $html .= '</div>';
        }

        return $html;
    }

    /**
     * @param array<string, ProviderInterface[]> $groupedProviders
     */
    private function addProviderDropDownToDocHeader(ModuleTemplate $view, array $groupedProviders, ProviderInterface $selectedProvider): void
    {
        $languageService = $this->getLanguageService();
        $dropDown = $this->componentFactory->createDropDownButton()
            ->setLabel($languageService->translate('moduleMenu.dropdown.label', 'lowlevel.messages'))
            ->setShowLabelText(true)
            ->setShowActiveLabelText(true)
            ->setSearchable(true);
        foreach ($groupedProviders as $group => $providers) {
            $dropDown->addItem(
                $this->componentFactory->createDropDownHeader()
                    ->setLabel($this->configurationProviderRegistry->getGroupLabel((string)$group, $languageService))
            );
            foreach ($providers as $provider) {
                $dropDown->addItem(
                    $this->componentFactory->createDropDownRadio()
                        ->setHref((string)$this->uriBuilder->buildUriFromRoute('system_config', ['tree' => $provider->getIdentifier()]))
                        ->setLabel($provider->getLabel())
                        ->setActive($provider === $selectedProvider)
                );
            }
        }
        $view->getDocHeaderComponent()->getButtonBar()->addButton($dropDown, ButtonBar::BUTTON_POSITION_LEFT, 0);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
