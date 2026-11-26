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

namespace TYPO3\CMS\Backend\Tests\Functional\Template\Components\Buttons\Action;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\Buttons\Action\ShortcutButton;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ShortcutButtonTest extends FunctionalTestCase
{
    private const string FIXTURES_PATH_PATTERN = __DIR__ . '/../../../Fixtures/%s.php';

    #[Test]
    public function isButtonValid(): void
    {
        self::assertFalse($this->get(ShortcutButton::class)->isValid());
        self::assertFalse($this->get(ShortcutButton::class)->setRouteIdentifier('records')->isValid());
        self::assertFalse($this->get(ShortcutButton::class)->setDisplayName('Some module anme')->isValid());
        self::assertTrue($this->get(ShortcutButton::class)->setRouteIdentifier('records')->setDisplayName('Some module anme')->isValid());
    }

    #[Test]
    public function buttonIsNotRenderedForUserWithInsufficientPermissions(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/be_users_no_bookmarks.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $result = $this->get(ShortcutButton::class)->setRouteIdentifier('records')->setDisplayName('Some module anme')->render();
        self::assertStringContainsString('Copy URL of this record', $result);
        self::assertStringNotContainsString('actions-system-shortcut', $result);
    }

    #[DataProvider('rendersCorrectMarkupDataProvider')]
    #[Test]
    public function rendersCorrectMarkup(\Closure $configureButton, string $expectedMarkupFile): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $serverParams = array_replace($_SERVER, ['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/index.php']);
        $request = new ServerRequest('http://example.com/typo3/index.php', 'GET', null, $serverParams);
        $GLOBALS['TYPO3_REQUEST'] = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($serverParams));

        self::assertEquals(
            $this->normalizeSpaces(require sprintf(self::FIXTURES_PATH_PATTERN, $expectedMarkupFile)),
            $this->normalizeSpaces($configureButton($this->get(ShortcutButton::class))->render())
        );
    }

    public static function rendersCorrectMarkupDataProvider(): \Generator
    {
        yield 'Recordlist' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('records')
                ->setDisplayName('Recordlist')
                ->setCopyUrlToClipboard(false),
            'RecordList',
        ];
        yield 'Recordlist with copyToClipboard action' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('records')
                ->setDisplayName('Recordlist'),
            'RecordListCopyToClipboard',
        ];
        yield 'Recordlist - single table view' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('records')
                ->setDisplayName('Recordlist - single table view')
                ->setCopyUrlToClipboard(false)
                ->setArguments([
                    'id' => 123,
                    'table' => 'some_table',
                    'GET' => [
                        'clipBoard' => 1,
                    ],
                ]),
            'RecordListSingleTable',
        ];
        yield 'Recordlist - single table view with copyToClipboard action' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('records')
                ->setDisplayName('Recordlist - single table view')
                ->setArguments([
                    'id' => 123,
                    'table' => 'some_table',
                    'GET' => [
                        'clipBoard' => 1,
                    ],
                ]),
            'RecordListSingleTableCopyToClipboard',
        ];
        yield 'With special route identifier' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('record_edit')
                ->setDisplayName('Edit record')
                ->setCopyUrlToClipboard(false),
            'SpecialRouteIdentifier',
        ];
        yield 'With special route identifier and arguments' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('record_edit')
                ->setDisplayName('Edit record')
                ->setCopyUrlToClipboard(false)
                ->setArguments([
                    'id' => 123,
                    'edit' => [
                        'pages' => [
                            123 => 'edit',
                        ],
                        'overrideVals' => [
                            'pages' => [
                                'sys_language_uid' => 1,
                            ],
                        ],
                    ],
                    'returnUrl' => 'some/url',
                ]),
            'SpecialRouteIdentifierWithArguments',
        ];
        yield 'With special route identifier and arguments - copyToClipboard' => [
            static fn(ShortcutButton $button): ShortcutButton => $button
                ->setRouteIdentifier('record_edit')
                ->setDisplayName('Edit record')
                ->setArguments([
                    'id' => 123,
                    'edit' => [
                        'pages' => [
                            123 => 'edit',
                        ],
                        'overrideVals' => [
                            'pages' => [
                                'sys_language_uid' => 1,
                            ],
                        ],
                    ],
                    'returnUrl' => 'some/url',
                ]),
            'SpecialRouteIdentifierWithArgumentsCopyToClipboard',
        ];
    }

    /**
     * Normalizes spaces for comparing markup.
     * + `    <` will be `<` (removing leading spaces before `<` on a line)
     * + `    href=""` will be ` href=""` (reducing multiple leading spaces to just one space)
     * + `\n</span>\n</span>` will be `</span></span>` (removing all vertical spaces - like new lines)
     */
    private function normalizeSpaces(string $html): string
    {
        return preg_replace(
            ['/^\s+(?=<)/m', '/^\s+(?!<)/m', '/\v+/'],
            ['', ' ', ''],
            $html
        );
    }
}
