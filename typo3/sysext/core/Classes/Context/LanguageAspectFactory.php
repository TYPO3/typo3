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

namespace TYPO3\CMS\Core\Context;

use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\LanguageMode;

/**
 * A simple factory to create a language aspect.
 */
final readonly class LanguageAspectFactory
{
    /**
     * - "overlays": records are overlaid with their translation, records without a record in the
     *   default language are included. Untranslated records of the default language are kept if
     *   the default language is part of the fallback chain. A page that does not exist in the
     *   requested language is looked up along the fallback chain.
     * - "free": only records of the content language are fetched, without overlays. A page that
     *   does not exist in the requested language is not found.
     *
     * "pageNotFound" ends the chain.
     */
    public static function createFromSiteLanguage(SiteLanguage $language): LanguageAspect
    {
        $languageId = $language->getLanguageId();
        $fallbackOrder = $language->getFallbackLanguageIds();
        $overlayType = match ($language->getLanguageMode()) {
            LanguageMode::Overlays => in_array(LanguageMarker::DEFAULT_LANGUAGE, $fallbackOrder, true)
                ? LanguageAspect::OVERLAYS_MIXED
                : LanguageAspect::OVERLAYS_ON_WITH_FLOATING,
            LanguageMode::Free => LanguageAspect::OVERLAYS_OFF,
        };
        $fallbackOrder[] = 'pageNotFound';
        return new LanguageAspect($languageId, $languageId, $overlayType, $fallbackOrder);
    }
}
