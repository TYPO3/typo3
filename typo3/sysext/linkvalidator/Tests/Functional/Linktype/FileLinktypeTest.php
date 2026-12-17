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

namespace TYPO3\CMS\Linkvalidator\Tests\Functional\Linktype;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Linkvalidator\Linktype\FileLinktype;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileLinktypeTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'linkvalidator',
    ];

    public static function getBrokenUrlNamesFileByIdentifierAndIdDataProvider(): array
    {
        return [
            'link field' => ['file:88', '1:/user_upload/missing.pdf (id=88)'],
            'rich text field' => ['t3://file?uid=88', '1:/user_upload/missing.pdf (id=88)'],
            'rich text field with further parameters' => ['t3://file?foo=bar&amp;uid=88', '1:/user_upload/missing.pdf (id=88)'],
            'file that does not exist' => ['t3://file?uid=99', '(id=99)'],
            'combined identifier' => ['file:1:/user_upload/missing.pdf', '1:/user_upload/missing.pdf'],
        ];
    }

    #[DataProvider('getBrokenUrlNamesFileByIdentifierAndIdDataProvider')]
    #[Test]
    public function getBrokenUrlNamesFileByIdentifierAndId(string $url, string $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/sys_file_missing.csv');

        self::assertSame($expected, $this->get(FileLinktype::class)->getBrokenUrl(['url' => $url]));
    }
}
