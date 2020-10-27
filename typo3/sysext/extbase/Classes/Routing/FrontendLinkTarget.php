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

namespace TYPO3\CMS\Extbase\Routing;

/**
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
final class FrontendLinkTarget extends AbstractLinkTarget
{
    private int $pageType = 0;
    private string $format = '';
    private int|string|null $language = null;
    private ?string $scheme = null;

    public function __construct(private int $pageId) {}

    #[\NoDiscard]
    public function withPageId(int $pageId): self
    {
        return clone($this, ['pageId' => $pageId]);
    }

    #[\NoDiscard]
    public function withPageType(int $pageType): self
    {
        return clone($this, ['pageType' => $pageType]);
    }

    /**
     * Specifies the format of the target (e.g. "html" or "xml")
     */
    #[\NoDiscard]
    public function withFormat(string $format): self
    {
        if ($format === '') {
            throw new \InvalidArgumentException(
                sprintf(
                    'Argument $format of method %s must not be an empty string. To unset the format, use withoutFormat() instead',
                    __METHOD__
                ),
                1603811950
            );
        }

        return clone($this, ['format' => $format]);
    }

    #[\NoDiscard]
    public function withoutFormat(): self
    {
        return clone($this, ['format' => '']);
    }

    /**
     * @param int|string $language A language id, or the literal "current" to enforce the currently active language
     */
    #[\NoDiscard]
    public function withLanguage(int|string $language): self
    {
        return clone($this, ['language' => $language]);
    }

    #[\NoDiscard]
    public function withoutLanguage(): self
    {
        return clone($this, ['language' => null]);
    }

    #[\NoDiscard]
    public function withScheme(string $scheme): self
    {
        return clone($this, ['scheme' => $scheme]);
    }

    public function getPageId(): int
    {
        return $this->pageId;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getPageType(): int
    {
        return $this->pageType;
    }

    public function getLanguage(): int|string|null
    {
        return $this->language;
    }

    public function getScheme(): ?string
    {
        return $this->scheme;
    }

    /**
     * @return list<string>
     */
    protected function getForbiddenArguments(): array
    {
        return [];
    }
}
