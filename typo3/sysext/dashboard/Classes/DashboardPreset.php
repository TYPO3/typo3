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

namespace TYPO3\CMS\Dashboard;

use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * @internal
 */
final readonly class DashboardPreset implements \JsonSerializable
{
    /**
     * @param list<array{identifier: string, settings?: array<string, mixed>}> $widgets
     */
    public function __construct(
        private string $identifier,
        private string $title,
        private string $description,
        private string $icon = 'content-dashboard',
        private array $widgets = [],
        private bool $showInWizard = true
    ) {}

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getIconIdentifier(): string
    {
        return $this->icon;
    }

    public function getTitle(): string
    {
        return $this->getLanguageService()->sL($this->title) ?: $this->title;
    }

    public function getDescription(): string
    {
        return $this->getLanguageService()->sL($this->description) ?: $this->description;
    }

    /**
     * @return list<array{identifier: string, settings?: array<string, mixed>}>
     */
    public function getDefaultWidgets(): array
    {
        return $this->widgets;
    }

    public function isShowInWizard(): bool
    {
        return $this->showInWizard;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    public function jsonSerialize(): array
    {
        return [
            'identifier' => $this->getIdentifier(),
            'title' => $this->getTitle(),
            'description' => $this->getDescription(),
            'icon' => $this->getIconIdentifier(),
            'widgets' => $this->getDefaultWidgets(),
            'showInWizard' => $this->isShowInWizard(),
        ];
    }

    public static function __set_state(array $state): self
    {
        return new self(...$state);
    }
}
