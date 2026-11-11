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

namespace TYPO3\CMS\Core\Site;

/**
 * How records of a site language relate to records of the default language,
 * configured as "languageMode" of a site language.
 */
enum LanguageMode: string
{
    /**
     * Translations are overlays of records in the default language. Records which are not
     * translated are taken from the languages of the fallback chain.
     */
    case Overlays = 'overlays';

    /**
     * Records of the language are independent of the default language, no overlays
     * are done and the fallback chain is not used.
     */
    case Free = 'free';
}
