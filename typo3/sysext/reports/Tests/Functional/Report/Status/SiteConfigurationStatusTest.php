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

namespace TYPO3\CMS\Reports\Tests\Functional\Report\Status;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Report\Status\SiteConfigurationStatus;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SiteConfigurationStatusTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['reports'];

    #[Test]
    public function formerFallbackTypesInSiteConfigurationFilesAreReported(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => 'https://website.local/',
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
                ['languageId' => 1, 'title' => 'Deutsch', 'base' => '/de/', 'locale' => 'de_DE.UTF-8', 'fallbackType' => 'strict', 'fallbacks' => '0'],
                ['languageId' => 2, 'title' => 'Dansk', 'base' => '/da/', 'locale' => 'da_DK.UTF-8', 'languageMode' => 'overlays', 'fallbacks' => '0'],
            ],
        ]);

        $status = $this->get(SiteConfigurationStatus::class)->getStatus()['siteLanguageFallbackType'];

        self::assertSame('Language mode of site languages', $status->getTitle());
        self::assertSame('1 site language(s) use the deprecated option "fallbackType"', $status->getValue());
        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->getSeverity());
        self::assertStringContainsString('Deutsch', $status->getMessage());
        self::assertStringNotContainsString('Dansk', $status->getMessage());
        self::assertStringContainsString('Untranslated pages result in &quot;page not found&quot;', $status->getMessage());
    }
}
