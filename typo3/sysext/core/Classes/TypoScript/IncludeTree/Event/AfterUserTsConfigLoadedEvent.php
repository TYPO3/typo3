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

namespace TYPO3\CMS\Core\TypoScript\IncludeTree\Event;

/**
 * Extensions can modify the user TSconfig strings after they have been collected
 * from all sources: extensions, backend user groups and the backend user itself.
 * TSconfig added here is evaluated last and can therefore override or extend
 * any of these.
 */
final class AfterUserTsConfigLoadedEvent
{
    /**
     * @param array<string|int, string> $tsConfig
     */
    public function __construct(private array $tsConfig) {}

    /**
     * @return array<string|int, string>
     */
    public function getTsConfig(): array
    {
        return $this->tsConfig;
    }

    public function addTsConfig(string $tsConfig): void
    {
        $this->tsConfig[] = $tsConfig;
    }

    /**
     * @param array<string|int, string> $tsConfig
     */
    public function setTsConfig(array $tsConfig): void
    {
        $this->tsConfig = $tsConfig;
    }
}
