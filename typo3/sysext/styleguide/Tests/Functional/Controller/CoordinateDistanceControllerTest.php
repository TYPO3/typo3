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

namespace TYPO3\CMS\Styleguide\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Styleguide\TcaDataGenerator\GeneratorFrontend;
use TYPO3\CMS\Styleguide\TcaDataGenerator\RecordFinder;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CoordinateDistanceControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
        'felogin',
        'form',
        'indexed_search',
        'seo',
        'styleguide',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->get(GeneratorFrontend::class)->create('/', 0, true);
    }

    public static function pluginRendersPlacesAndDistanceDataProvider(): array
    {
        return [
            'FlexForm' => ['styleguide_coordinatedistanceflexform', 'read from the FlexForm settings'],
            'TCA' => ['styleguide_coordinatedistancetca', 'read from the type=coordinate columns'],
        ];
    }

    #[DataProvider('pluginRendersPlacesAndDistanceDataProvider')]
    #[Test]
    public function pluginRendersPlacesAndDistance(string $cType, string $expectedSource): void
    {
        $rootPageId = (int)$this->get(RecordFinder::class)->findUidsOfFrontendPages(['tx_styleguide_frontend_root'])[0];
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('http://localhost/styleguide-demo-' . $rootPageId . $this->getPageSlugOfContentType($cType))
        );
        $content = html_entity_decode((string)$response->getBody());

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString($expectedSource, $content);
        self::assertStringContainsString('55.6761, 12.5683', $content);
        self::assertStringContainsString('55° 40′ 34.0″ N, 12° 34′ 5.9″ E', $content);
        self::assertStringContainsString('{"lat":55.6761,"lng":12.5683}', $content);
        self::assertStringContainsString('51.2277, 6.7735', $content);
        self::assertStringContainsString('51° 13′ 39.7″ N, 6° 46′ 24.6″ E', $content);
        self::assertStringContainsString('The distance between both places is 625.6 km (388.7 miles)', $content);
        self::assertStringContainsString('That is quite a commute', $content);
    }

    private function getPageSlugOfContentType(string $cType): string
    {
        $pageId = (int)$this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['pid'], 'tt_content', ['CType' => $cType, 'tx_styleguide_containsdemo' => 'tx_styleguide_frontend'])
            ->fetchOne();
        return (string)$this->getConnectionPool()->getConnectionForTable('pages')
            ->select(['slug'], 'pages', ['uid' => $pageId])
            ->fetchOne();
    }
}
