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

namespace TYPO3\CMS\Redirects\Tests\Functional\Hooks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class HandleNewRedirectRecordTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['redirects'];

    public static function newRedirectDataProvider(): iterable
    {
        foreach (['short_url', 'qrcode'] as $type) {
            yield $type . ': admin without value' => [$type, 1, [], 1];
            yield $type . ': admin disables' => [$type, 1, ['keep_query_parameters' => 0], 0];
            yield $type . ': editor without field permission' => [$type, 2, [], 1];
            yield $type . ': editor without field permission cannot disable' => [$type, 2, ['keep_query_parameters' => 0], 1];
            yield $type . ': editor with field permission disables' => [$type, 3, ['keep_query_parameters' => 0], 0];
        }
    }

    #[DataProvider('newRedirectDataProvider')]
    #[Test]
    public function newRecordKeepsQueryParametersAndIsProtected(string $type, int $userId, array $submitted, int $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/NewRedirectUsers.csv');
        $backendUser = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $record = ['pid' => 1, 'redirect_type' => $type, 'source_host' => '*', 'target' => 't3://page?uid=1'] + $submitted;
        if ($type === 'short_url') {
            $record['source_path'] = '/spring';
        }

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['sys_redirect' => ['NEW1' => $record]], []);
        $dataHandler->process_datamap();

        $row = $this->getConnectionPool()->getConnectionForTable('sys_redirect')
            ->select(['keep_query_parameters', 'protected'], 'sys_redirect', ['uid' => $dataHandler->substNEWwithIDs['NEW1']])
            ->fetchAssociative();
        self::assertSame(['keep_query_parameters' => $expected, 'protected' => 1], array_map(intval(...), $row));
    }
}
