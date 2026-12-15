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

namespace TYPO3\CMS\Install\Tests\Functional\Database;

/**
 * Rewrites the "Default" connection configuration of the test instance into
 * variants the installer has to cope with, e.g. from environment based settings.
 */
trait DefaultConnectionConfigurationTrait
{
    private function configureDefaultConnectionPortAsString(): void
    {
        $connectionParams = &$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'];
        $connectionParams['port'] = (string)$this->getDefaultConnectionPort($connectionParams);
    }

    private function configureDefaultConnectionAsUrl(): void
    {
        $connectionParams = &$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'];
        $scheme = str_replace('_', '-', (string)$connectionParams['driver']);
        if (str_contains($scheme, 'sqlite')) {
            $url = $scheme . ':///' . $connectionParams['path'];
        } else {
            $url = sprintf(
                '%s://%s:%s@%s:%s/%s',
                $scheme,
                rawurlencode((string)$connectionParams['user']),
                rawurlencode((string)$connectionParams['password']),
                $connectionParams['host'],
                $this->getDefaultConnectionPort($connectionParams),
                rawurlencode((string)$connectionParams['dbname']),
            );
        }
        unset(
            $connectionParams['driver'],
            $connectionParams['host'],
            $connectionParams['port'],
            $connectionParams['user'],
            $connectionParams['password'],
            $connectionParams['dbname'],
            $connectionParams['path'],
        );
        $connectionParams['url'] = $url;
    }

    /**
     * The test instance may rely on the default port of the driver.
     */
    private function getDefaultConnectionPort(array $connectionParams): int
    {
        return (int)($connectionParams['port'] ?? (str_contains((string)$connectionParams['driver'], 'pgsql') ? 5432 : 3306));
    }
}
