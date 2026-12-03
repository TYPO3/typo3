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

namespace TYPO3\CMS\Redirects\Tests\Functional\Data;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Redirects\Data\SourceHostProvider;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestSecurityVoter\Voter\RestrictedSiteLanguageVoter;

final class SourceHostProviderTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en-US'],
        'FR' => ['id' => RestrictedSiteLanguageVoter::LANGUAGE, 'title' => 'French', 'locale' => 'fr-FR'],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_security_voter',
    ];

    #[Test]
    public function securityVotersDecideOnTheLanguagesOfAdmins(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->writeSiteConfiguration(
            'bar',
            $this->buildSiteConfiguration(13, 'https://bar.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', 'https://bar.fr/'),
            ],
        );
        $this->setUpBackendUser(1);

        self::assertSame(['bar.com'], $this->get(SourceHostProvider::class)->getHosts());
    }
}
