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

namespace TYPO3\CMS\Backend\Tests\Unit\Form\FieldControl;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\FieldControl\LinkPopup;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class LinkPopupTest extends UnitTestCase
{
    #[Test]
    public function renderPassesEffectivePidToLinkBrowser(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'encryption-key';
        $GLOBALS['LANG'] = self::createStub(LanguageService::class);

        $uriBuilderMock = $this->createMock(UriBuilder::class);
        $uriBuilderMock->expects($this->once())
            ->method('buildUriFromRoute')
            ->with('wizard_link', self::callback(static fn(array $parameters): bool => $parameters['P']['pid'] === 42))
            ->willReturn(new Uri());

        $linkPopup = new LinkPopup($uriBuilderMock, new HashService());
        $linkPopup->setData([
            'tableName' => 'pages',
            'fieldName' => 'link',
            'effectivePid' => 42,
            'databaseRow' => [
                'uid' => 'NEW64f1a2b3c4d5e',
                'pid' => 0,
            ],
            'renderData' => [
                'fieldControlOptions' => [],
            ],
            'parameterArray' => [
                'itemFormElName' => 'data[pages][NEW64f1a2b3c4d5e][link]',
            ],
        ]);
        $linkPopup->render();
    }
}
