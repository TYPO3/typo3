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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\FormFlexAjaxController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FormFlexAjaxControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
            ]
        );
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function containerAddResolvesRecordTypeSpecificDataStructureForNewRecord(): void
    {
        $this->setUpTcaWithRecordTypeSpecificDataStructure();

        $request = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withParsedBody([
                'vanillaUid' => '1',
                'databaseRowUid' => 'NEW59c1062549e56282348897',
                'command' => 'new',
                'tableName' => 'aTable',
                'fieldName' => 'aFlexField',
                'recordTypeValue' => 'aTypeWithSection',
                'flexFormSheetName' => 'sSection',
                'flexFormFieldName' => 'section_1',
                'flexFormContainerName' => 'container_1',
            ]);

        $response = $this->get(FormFlexAjaxController::class)->containerAdd($request);
        $html = json_decode((string)$response->getBody(), true)['html'];

        self::assertStringContainsString('[container_1][el][input_1][vDEF]', $html);
    }

    private function setUpTcaWithRecordTypeSpecificDataStructure(): void
    {
        $GLOBALS['TCA']['aTable'] = [
            'ctrl' => [
                'title' => 'aTable',
                'label' => 'uid',
                'type' => 'aTypeField',
                'security' => [
                    'ignorePageTypeRestriction' => true,
                ],
            ],
            'columns' => [
                'aTypeField' => [
                    'label' => 'aTypeField',
                    'config' => [
                        'type' => 'select',
                        'renderType' => 'selectSingle',
                        'items' => [
                            ['label' => 'aTypeWithoutSection', 'value' => 'aTypeWithoutSection'],
                            ['label' => 'aTypeWithSection', 'value' => 'aTypeWithSection'],
                        ],
                    ],
                ],
                'aFlexField' => [
                    'label' => 'aFlexField',
                    'config' => [
                        'type' => 'flex',
                        'ds' => '
                            <T3DataStructure>
                                <sheets>
                                    <sDEF>
                                        <ROOT>
                                            <type>array</type>
                                            <el>
                                                <default_input>
                                                    <label>default_input</label>
                                                    <config>
                                                        <type>input</type>
                                                    </config>
                                                </default_input>
                                            </el>
                                        </ROOT>
                                    </sDEF>
                                </sheets>
                            </T3DataStructure>
                        ',
                    ],
                ],
            ],
            'types' => [
                'aTypeWithoutSection' => [
                    'showitem' => 'aTypeField, aFlexField',
                ],
                'aTypeWithSection' => [
                    'showitem' => 'aTypeField, aFlexField',
                    'columnsOverrides' => [
                        'aFlexField' => [
                            'config' => [
                                'ds' => '
                                    <T3DataStructure>
                                        <sheets>
                                            <sSection>
                                                <ROOT>
                                                    <type>array</type>
                                                    <el>
                                                        <section_1>
                                                            <title>section_1</title>
                                                            <type>array</type>
                                                            <section>1</section>
                                                            <el>
                                                                <container_1>
                                                                    <type>array</type>
                                                                    <title>container_1</title>
                                                                    <el>
                                                                        <input_1>
                                                                            <label>input_1</label>
                                                                            <config>
                                                                                <type>input</type>
                                                                            </config>
                                                                        </input_1>
                                                                    </el>
                                                                </container_1>
                                                            </el>
                                                        </section_1>
                                                    </el>
                                                </ROOT>
                                            </sSection>
                                        </sheets>
                                    </T3DataStructure>
                                ',
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }
}
