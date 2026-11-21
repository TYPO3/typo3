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

namespace TYPO3\CMS\Backend\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Command\BackendModulesTree;
use TYPO3\CMS\Backend\Module\ModuleRegistry;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendModulesTreeTest extends FunctionalTestCase
{
    #[Test]
    public function modulesFollowTheirMainModuleWithTranslatedTitles(): void
    {
        $languageService = $this->get(LanguageServiceFactory::class)->create('en');
        $registry = $this->get(ModuleRegistry::class);
        $tree = $this->get(BackendModulesTree::class)->create(
            'Backend Modules',
            $registry->getModules(),
            $this->get('backend.modules')->getArrayCopy(),
            $languageService
        );

        $entries = $tree->getEntries();
        $identifiers = array_map(static fn(BrowsableEntry $entry): string => $entry->identifier, $entries);
        $content = array_search('content', $identifiers, true);
        $layout = array_search('web_layout', $identifiers, true);
        self::assertIsInt($content);
        self::assertIsInt($layout);
        self::assertLessThan($layout, $content);
        $contentTitle = $languageService->sL($registry->getModule('content')->getTitle());
        $layoutTitle = $languageService->sL($registry->getModule('web_layout')->getTitle());
        self::assertSame($contentTitle, $entries[$content]->groupLabel);
        self::assertSame($contentTitle, $entries[$layout]->groupLabel);
        self::assertSame($layoutTitle, $entries[$layout]->label);
        self::assertSame('Backend Modules', $tree->getTitle());
        self::assertTrue($tree->supportsLabels());
    }

    #[Test]
    public function moduleDataShowsItsRegistration(): void
    {
        $languageService = $this->get(LanguageServiceFactory::class)->create('en');
        $registry = $this->get(ModuleRegistry::class);
        $tree = $this->get(BackendModulesTree::class)->create(
            'Backend Modules',
            $registry->getModules(),
            $this->get('backend.modules')->getArrayCopy(),
            $languageService
        );

        $raw = $tree->load('web_layout');
        self::assertSame('web_layout', $raw['identifier']);
        self::assertSame('typo3/cms-backend', $raw['packageName']);
        self::assertSame('content', $raw['parentIdentifier']);
        self::assertSame($registry->getModule('web_layout')->getTitle(), $raw['title']);
        self::assertSame($registry->getModule('web_layout')->getPath(), $raw['path']);
        self::assertContains('web_layout', $tree->load('content')['submodules']);
    }
}
