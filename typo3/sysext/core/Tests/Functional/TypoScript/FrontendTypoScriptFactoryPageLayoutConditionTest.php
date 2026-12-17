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

namespace TYPO3\CMS\Core\Tests\Functional\TypoScript;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Test Frontend TypoScript 'tree.pagelayout' related condition matching.
 */
final class FrontendTypoScriptFactoryPageLayoutConditionTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];
    private const int ROOT_PAGE_ID = 1;

    public function setUp(): void
    {
        parent::setUp();
        $this->writeSiteConfiguration(
            'tree_page_layout_test',
            $this->buildSiteConfiguration(self::ROOT_PAGE_ID, '/'),
        );
    }

    #[Test]
    public function treePageLayoutConditionMetForBackendLayoutOnRootPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutOnRoot.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutOnRootSetup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));
        self::assertStringContainsString('Default Layout', (string)$response->getBody());
    }

    #[Test]
    public function treePageLayoutConditionNotMetForBackendLayoutNextLevelOnRootPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutNextLevelOnRoot.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutNextLevelOnRootSetup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));
        self::assertStringNotContainsString('Default Layout', (string)$response->getBody());
    }

    #[Test]
    public function treePageLayoutConditionMetForBackendLayoutNextLevelInheritedOnSubpageLevel1(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRoot.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSetup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/subpage'));
        self::assertStringContainsString('Inherited Layout', (string)$response->getBody());
    }

    #[Test]
    public function treePageLayoutConditionMetForBackendLayoutNextLevelInheritedOnSubpageLevel2(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride1.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride1Setup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/subpage/subpage-2'));
        self::assertStringContainsString('Inherited Layout', (string)$response->getBody());
    }

    #[Test]
    public function treePageLayoutConditionMetForBackendLayoutOnSubpageLevel3(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride2.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride2Setup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/subpage/subpage-2/subpage-3'));
        self::assertStringContainsString('Extra Layout', (string)$response->getBody());
    }

    #[Test]
    public function treePageLayoutConditionMetForBackendLayoutNextLevelOverrideOnSubpageLevel3(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride3.csv');
        $this->setUpFrontendRootPage(
            self::ROOT_PAGE_ID,
            [
                'EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactoryPageLayoutCondition/backendLayoutAndNextLevelOnRootSubOverride3Setup.typoscript',
            ]
        );
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/subpage/subpage-2/subpage-3'));
        self::assertStringContainsString('Extra Layout', (string)$response->getBody());
    }
}
