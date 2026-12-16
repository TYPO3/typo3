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

namespace TYPO3\CMS\Beuser\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Beuser\Service\UserInformationService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UserInformationServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['beuser'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_groups.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    public static function groupInformationDataProvider(): array
    {
        return [
            'visible group' => [3],
            'hidden group' => [1],
        ];
    }

    #[DataProvider('groupInformationDataProvider')]
    #[Test]
    public function getGroupInformationResolvesPermissionsOfGroup(int $groupId): void
    {
        $data = $this->get(UserInformationService::class)->getGroupInformation($groupId);

        self::assertSame($groupId, (int)$data['group']['uid']);
        self::assertSame([$groupId], array_map(intval(...), $data['groups']['inherit']));
        self::assertArrayHasKey('pages', $data['tables']['tables_modify']);
        self::assertArrayHasKey('tt_content', $data['tables']['tables_modify']);
        self::assertNotEmpty($data['modules']);
    }
}
