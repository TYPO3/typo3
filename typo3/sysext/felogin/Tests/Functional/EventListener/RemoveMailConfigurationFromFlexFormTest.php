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

namespace TYPO3\CMS\FrontendLogin\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Extbase\Configuration\FrontendConfigurationManager;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RemoveMailConfigurationFromFlexFormTest extends FunctionalTestCase
{
    private const FLEXFORM = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?>
<T3FlexForms>
    <data>
        <sheet index="sDEF">
            <language index="lDEF">
                <field index="settings.email.templateRootPaths.100">
                    <value index="vDEF">fileadmin/user_upload/templates/</value>
                </field>
                <field index="settings.email.templateName">
                    <value index="vDEF">Injected</value>
                </field>
                <field index="settings.email_from">
                    <value index="vDEF">attacker@example.com</value>
                </field>
                <field index="settings.email_fromName">
                    <value index="vDEF">Attacker</value>
                </field>
                <field index="settings.showForgotPassword">
                    <value index="vDEF">1</value>
                </field>
            </language>
        </sheet>
    </data>
</T3FlexForms>';

    private const TYPOSCRIPT = [
        'plugin.' => [
            'tx_felogin_login.' => [
                'settings.' => [
                    'email.' => [
                        'templateName' => 'PasswordRecovery',
                        'templateRootPaths.' => ['20' => 'EXT:felogin/Resources/Private/Email/Templates/'],
                    ],
                    'email_from' => 'noreply@example.com',
                    'email_fromName' => 'Example',
                    'showForgotPassword' => '0',
                ],
            ],
            'tx_foo_bar.' => [
                'settings.' => [
                    'email_from' => 'noreply@example.com',
                ],
            ],
        ],
    ];
    protected bool $initializeDatabase = false;

    protected array $coreExtensionsToLoad = ['felogin'];

    #[Test]
    public function mailConfigurationOfLoginPluginIsNotTakenFromFlexForm(): void
    {
        $settings = $this->getSettings('Felogin', 'Login');

        self::assertSame(
            [
                'templateName' => 'PasswordRecovery',
                'templateRootPaths' => [20 => 'EXT:felogin/Resources/Private/Email/Templates/'],
            ],
            $settings['email']
        );
        self::assertSame('noreply@example.com', $settings['email_from']);
        self::assertSame('Example', $settings['email_fromName']);
        self::assertSame('1', $settings['showForgotPassword']);
    }

    #[Test]
    public function mailConfigurationOfOtherPluginsIsTakenFromFlexForm(): void
    {
        $settings = $this->getSettings('Foo', 'Bar');

        self::assertSame('attacker@example.com', $settings['email_from']);
    }

    private function getSettings(string $extensionName, string $pluginName): array
    {
        $contentObject = $this->get(ContentObjectRenderer::class);
        $contentObject->data = ['pi_flexform' => self::FLEXFORM];
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray(self::TYPOSCRIPT);
        $request = (new ServerRequest())
            ->withAttribute('currentContentObject', $contentObject)
            ->withAttribute('frontend.typoscript', $frontendTypoScript);
        $configuration = $this->get(FrontendConfigurationManager::class)->getConfiguration(
            $request,
            ['extensionName' => $extensionName, 'pluginName' => $pluginName],
        );
        return $configuration['settings'];
    }
}
