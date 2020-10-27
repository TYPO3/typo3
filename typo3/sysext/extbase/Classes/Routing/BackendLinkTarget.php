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
final class BackendLinkTarget extends AbstractLinkTarget
{
    private int|string|null $pageId = null;

    public function __construct(private string $route) {}

    /**
     * An "id" argument takes precedence over the page id.
     *
     * @param int|string $pageUid Usually a page uid, but any value accepted by the "id" GET parameter is valid
     */
    #[\NoDiscard]
    public function withPageId(int|string $pageUid): self
    {
        return clone($this, ['pageId' => $pageUid]);
    }

    #[\NoDiscard]
    public function withoutPageId(): self
    {
        return clone($this, ['pageId' => null]);
    }

    public function getRoute(): string
    {
        return $this->route;
    }

    public function getPageId(): int|string|null
    {
        return $this->pageId;
    }

    /**
     * @return list<string>
     */
    protected function getForbiddenArguments(): array
    {
        return ['route'];
    }
}
