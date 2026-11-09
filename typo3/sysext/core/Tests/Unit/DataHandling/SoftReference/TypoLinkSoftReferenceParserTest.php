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

namespace TYPO3\CMS\Core\Tests\Unit\DataHandling\SoftReference;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class TypoLinkSoftReferenceParserTest extends AbstractSoftReferenceParserTestCase
{
    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container = new Container();
        $this->container->set(TypoLinkCodecService::class, new TypoLinkCodecService(new NoopEventDispatcher()));
        $this->container->set(EventDispatcherInterface::class, new NoopEventDispatcher());
        GeneralUtility::setContainer($this->container);
    }

    public static function findRefReturnsParsedElementsDataProvider(): array
    {
        return [
            'link to page' => [
                [
                    'content' => 't3://page?uid=42',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 't3://page?uid=42',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'pages:42',
                        'tokenValue' => 42,
                    ],
                ],
            ],
            'link to page with just a number' => [
                [
                    'content' => '42',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => '42',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'pages:42',
                        'tokenValue' => '42',
                    ],
                ],
            ],
            'link to page with just a number and type comma-separated' => [
                [
                    'content' => '42,100',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => '42,100',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'pages:42',
                        'tokenValue' => '42',
                    ],
                ],
            ],
            'link to external URL without scheme' => [
                [
                    'content' => 'www.example.com',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'www.example.com',
                ],
                [
                    'subst' => [
                        'type' => 'string',
                        'tokenValue' => 'http://www.example.com',
                    ],
                ],
            ],
            'link to external URL with scheme' => [
                [
                    'content' => 'https://www.example.com',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'https://www.example.com',
                ],
                [
                    'subst' => [
                        'type' => 'string',
                        'tokenValue' => 'https://www.example.com',
                    ],
                ],
            ],
            'link to email' => [
                [
                    'content' => 'mailto:test@example.com',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'mailto:test@example.com',
                ],
                [
                    'subst' => [
                        'type' => 'string',
                        'tokenValue' => 'test@example.com',
                    ],
                ],
            ],
            'link to email without schema' => [
                [
                    'content' => 'test@example.com',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'test@example.com',
                ],
                [
                    'subst' => [
                        'type' => 'string',
                        'tokenValue' => 'test@example.com',
                    ],
                ],
            ],
            'link to phone number' => [
                [
                    'content' => 'tel:0123456789',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'tel:0123456789',
                ],
                [
                    'subst' => [
                        'type' => 'string',
                        'tokenValue' => '0123456789',
                    ],
                ],
            ],
            'link with invalid content' => [
                [
                    'content' => 'Email: andrew@example.com',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'Email: andrew@example.com',
                    'error' => 'Couldn\'t decide typolink mode.',
                ],
                [
                    'error' => 'Couldn\'t decide typolink mode.',
                ],
            ],
        ];
    }

    #[DataProvider('findRefReturnsParsedElementsDataProvider')]
    #[Test]
    public function findRefReturnsParsedElements(array $softrefConfiguration, array $expectedElement): void
    {
        $linkService = new LinkService(new NoopEventDispatcher());
        $this->container->set(LinkService::class, $linkService);
        $subject = $this->getParserByKey('typolink');
        $subject->setParserKey('typolink', $softrefConfiguration);
        $result = $subject->parse(
            'tt_content',
            'bodytext',
            1,
            $softrefConfiguration['content']
        );
        $matchedElements = $result->toArray();

        self::assertTrue($result->hasMatched());
        self::assertArrayHasKey($softrefConfiguration['elementKey'], $matchedElements);

        // Remove tokenID as this one depends on the softrefKey and doesn't need to be verified
        unset($matchedElements[$softrefConfiguration['elementKey']]['subst']['tokenID']);

        $expectedElement['matchString'] = $softrefConfiguration['matchString'];
        self::assertEquals($expectedElement, $matchedElements[$softrefConfiguration['elementKey']]);
    }

    #[Test]
    public function numericFragmentOfPageLinkIsKeptAsPlainFragment(): void
    {
        $linkService = new LinkService(new NoopEventDispatcher());
        $this->container->set(LinkService::class, $linkService);
        $subject = $this->getParserByKey('typolink');
        $subject->setParserKey('typolink', []);
        $result = $subject->parse('tt_content', 'header_link', 1, 't3://page?uid=42#953');

        $matchedElements = array_values($result->toArray());
        self::assertCount(1, $matchedElements);
        self::assertSame('pages:42', $matchedElements[0]['subst']['recordRef']);
        self::assertSame('{softref:' . $matchedElements[0]['subst']['tokenID'] . '}#953', $result->getContent());
    }

    public static function findRefReturnsParsedElementsWithFileDataProvider(): array
    {
        return [
            'link to file' => [
                [
                    'content' => 't3://file?uid=42',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 't3://file?uid=42',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'sys_file:42',
                        'tokenValue' => 'file:42',
                    ],
                ],
            ],
            'file with t3 mixed syntax' => [
                [
                    'content' => 't3://file?identifier=42',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 't3://file?identifier=42',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'sys_file:42',
                        'tokenValue' => 'file:42',
                    ],
                ],
            ],
            'link to file with old FAL object syntax' => [
                [
                    'content' => 'file:42',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'file:42',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'sys_file:42',
                        'tokenValue' => 'file:42',
                    ],
                ],
            ],
            'link to file with simple file path' => [
                [
                    'content' => 'fileadmin/download.jpg',
                    'elementKey' => '8695f308356bcca1acac2749152a44a9:0',
                    'matchString' => 'fileadmin/download.jpg',
                ],
                [
                    'subst' => [
                        'type' => 'db',
                        'recordRef' => 'sys_file:42',
                        'tokenValue' => 'file:42',
                    ],
                ],
            ],
        ];
    }

    #[DataProvider('findRefReturnsParsedElementsWithFileDataProvider')]
    #[Test]
    public function findRefReturnsParsedElementsWithFile(array $softrefConfiguration, array $expectedElement): void
    {
        $storageObject = self::createStub(ResourceStorage::class);
        $storageObject->method('getUid')->willReturn(1);
        $fileObject = $this->createMock(File::class);
        $fileObject->expects($this->once())->method('getUid')->willReturn(42);
        $fileObject->method('getName')->willReturn('download.jpg');
        $fileObject->method('getIdentifier')->willReturn('fileadmin/download.jpg');

        $fileObject->method('getStorage')->willReturn($storageObject);

        $resourceFactory = $this->createMock(ResourceFactory::class);
        $resourceFactory->expects($this->atMost(PHP_INT_MAX))->method('getFileObject')->with('42')->willReturn($fileObject);
        // For `t3://file?identifier=42` handling
        $resourceFactory->expects($this->atMost(PHP_INT_MAX))->method('getFileObjectFromCombinedIdentifier')->with('42')->willReturn($fileObject);
        // For `file:42` and `fileadmin/download.jpg` handling
        $resourceFactory->method('retrieveFileOrFolderObject')->willReturnMap([
            ['42', $fileObject],
            ['fileadmin/download.jpg', $fileObject],
        ]);
        $this->container->set(ResourceFactory::class, $resourceFactory);
        $linkService = new LinkService(new NoopEventDispatcher());
        $this->container->set(LinkService::class, $linkService);

        $subject = $this->getParserByKey('typolink');
        $subject->setParserKey('typolink', $softrefConfiguration);
        $result = $subject->parse(
            'tt_content',
            'bodytext',
            1,
            $softrefConfiguration['content'],
        );

        $matchedElements = $result->toArray();
        self::assertTrue($result->hasMatched());

        // Remove tokenID as this one depends on the softrefKey and doesn't need to be verified
        unset($matchedElements[$softrefConfiguration['elementKey']]['subst']['tokenID']);

        $expectedElement['matchString'] = $softrefConfiguration['matchString'];
        self::assertEquals($expectedElement, $matchedElements[$softrefConfiguration['elementKey']]);
    }

    public static function findRefReturnsNullWithFolderDataProvider(): array
    {
        return [
            'link to folder' => [
                [
                    'content' => 't3://folder?storage=1&amp;identifier=%2Ffoo%2Fbar%2Fbaz',
                ],
            ],
        ];
    }

    #[DataProvider('findRefReturnsNullWithFolderDataProvider')]
    #[Test]
    public function findRefReturnsNullWithFolder(array $softrefConfiguration): void
    {
        $folderObject = self::createStub(Folder::class);

        $resourceFactory = $this->createMock(ResourceFactory::class);
        $resourceFactory->expects($this->once())->method('getFolderObjectFromCombinedIdentifier')
            ->with('1:/foo/bar/baz')->willReturn($folderObject);
        $this->container->set(ResourceFactory::class, $resourceFactory);
        $linkService = new LinkService(new NoopEventDispatcher());
        $this->container->set(LinkService::class, $linkService);

        $result = $this->getParserByKey('typolink')->parse(
            'tt_content',
            'bodytext',
            1,
            $softrefConfiguration['content']
        );

        self::assertFalse($result->hasMatched());
    }

    public static function getTypoLinkPartsThrowExceptionWithPharReferencesDataProvider(): array
    {
        return [
            'URL encoded local' => [
                'phar%3a//some-file.jpg',
            ],
            'URL encoded absolute' => [
                'phar%3a///path/some-file.jpg',
            ],
            'not URL encoded local' => [
                'phar://some-file.jpg',
            ],
            'not URL encoded absolute' => [
                'phar:///path/some-file.jpg',
            ],
        ];
    }

    #[DataProvider('getTypoLinkPartsThrowExceptionWithPharReferencesDataProvider')]
    #[Test]
    public function getTypoLinkPartsThrowExceptionWithPharReferences(string $pharUrl): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1530030672);
        $this->getParserByKey('typolink')->parse(
            'tt_content',
            'bodytext',
            1,
            $pharUrl
        );
    }
}
