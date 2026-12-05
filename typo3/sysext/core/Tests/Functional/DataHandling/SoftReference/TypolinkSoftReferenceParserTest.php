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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\SoftReference;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;
use TYPO3\CMS\Core\DataHandling\SoftReference\TypolinkSoftReferenceParser;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TypolinkSoftReferenceParserTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    #[IgnoreDeprecations]
    #[Test]
    public function appendLinkHandlerElementsEventIsTriggeredForUnknownLinkTypes(): void
    {
        $eventFired = false;
        $originalContent = '';

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-append-link-handler-elements-listener',
            static function (AppendLinkHandlerElementsEvent $event) use (&$eventFired, &$originalContent) {
                $eventFired = true;
                $originalContent = $event->getContent();
                $event->addElements([
                    $event->getTokenId() . ':0' => [
                        'matchString' => 'customhandler:123',
                        'subst' => [
                            'type' => 'db',
                            'recordRef' => 'tx_example:123',
                            'tokenID' => $event->getTokenId(),
                            'tokenValue' => 'customhandler:123',
                        ],
                    ],
                ]);
                $event->setContent('{softref:' . $event->getTokenId() . '}');
            }
        );

        $eventListener = $container->get(ListenerProvider::class);
        $eventListener->addListener(AppendLinkHandlerElementsEvent::class, 'test-append-link-handler-elements-listener');

        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'bodytext', 1, 'customhandler:123');

        self::assertTrue($eventFired);
        self::assertEquals('customhandler:123', $originalContent);
        self::assertTrue($result->hasMatched());

        $customElement = null;
        foreach ($result->toArray() as $element) {
            if ($element['matchString'] === 'customhandler:123') {
                $customElement = $element;
                break;
            }
        }

        self::assertNotNull($customElement);
        self::assertEquals('db', $customElement['subst']['type']);
        self::assertEquals('tx_example:123', $customElement['subst']['recordRef']);
        self::assertEquals('customhandler:123', $customElement['subst']['tokenValue']);
        self::assertStringContainsString('{softref:', $result->getContent());
    }

    #[Test]
    public function appendLinkHandlerElementsEventAddsErrorWhenNotResolved(): void
    {
        $eventFired = false;

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-append-link-handler-elements-no-resolve-listener',
            static function (AppendLinkHandlerElementsEvent $event) use (&$eventFired) {
                $eventFired = true;
            }
        );

        $eventListener = $container->get(ListenerProvider::class);
        $eventListener->addListener(AppendLinkHandlerElementsEvent::class, 'test-append-link-handler-elements-no-resolve-listener');

        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'bodytext', 1, 'customhandler:123');

        self::assertTrue($eventFired, 'AppendLinkHandlerElementsEvent should have been dispatched');
        self::assertTrue($result->hasMatched());

        $errorElement = null;
        foreach ($result->toArray() as $element) {
            if (isset($element['error'])) {
                $errorElement = $element;
                break;
            }
        }

        self::assertNotNull($errorElement);
        self::assertEquals('Couldn\'t decide typolink mode.', $errorElement['error']);
    }

    #[Test]
    public function appendLinkHandlerElementsEventAcceptsSoftReference(): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-append-link-handler-soft-reference-listener',
            static function (AppendLinkHandlerElementsEvent $event) {
                $event->addSoftReference(new SoftReference(
                    $event->getSoftReferences()[$event->getKey()]->matchString,
                    SoftReferenceSubstitution::forRecord($event->getTokenId(), 'customhandler:123', 'tx_example', 123, 'customhandler')
                ));
            }
        );
        $container->get(ListenerProvider::class)->addListener(AppendLinkHandlerElementsEvent::class, 'test-append-link-handler-soft-reference-listener');

        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'bodytext', 1, 'customhandler:123');

        $softReferences = array_values($result->getSoftReferences());
        self::assertCount(1, $softReferences);
        self::assertSame('customhandler:123', $softReferences[0]->matchString);
        self::assertSame('tx_example:123', $softReferences[0]->substitution?->getRecordReference());
        self::assertSame('customhandler', $softReferences[0]->substitution->linkType);
        self::assertSame('db', array_values($result->toArray())[0]['subst']['type']);
        self::assertSame('{softref:' . $softReferences[0]->substitution->tokenId . '}', $result->getContent());
    }

    #[IgnoreDeprecations]
    #[Test]
    public function customSubstitutionTypeOfAppendLinkHandlerElementsEventIsKept(): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-append-link-handler-custom-type-listener',
            static function (AppendLinkHandlerElementsEvent $event) {
                $event->addElements([
                    $event->getTokenId() . ':' . $event->getIdx() => [
                        'matchString' => $event->getContent(),
                        'subst' => [
                            'type' => 'customhandler',
                            'tokenID' => $event->getTokenId(),
                            'tokenValue' => '123',
                        ],
                    ],
                ]);
            }
        );
        $container->get(ListenerProvider::class)->addListener(AppendLinkHandlerElementsEvent::class, 'test-append-link-handler-custom-type-listener');

        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'bodytext', 1, 'customhandler:123');

        $element = array_values($result->toArray())[0];
        self::assertSame('customhandler', $element['subst']['type']);
        self::assertSame('123', $element['subst']['tokenValue']);
        self::assertNull(array_values($result->getSoftReferences())[0]->substitution);
    }

    public static function linkTypeOfSubstitutionIsSetDataProvider(): iterable
    {
        yield 'page' => ['t3://page?uid=1', 'page'];
        yield 'url' => ['https://example.org', 'url'];
        yield 'email' => ['mailto:foo@example.org', 'email'];
        yield 'telephone' => ['tel:+49123456789', 'telephone'];
    }

    #[DataProvider('linkTypeOfSubstitutionIsSetDataProvider')]
    #[Test]
    public function linkTypeOfSubstitutionIsSet(string $content, string $expectedLinkType): void
    {
        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'header_link', 1, $content);
        self::assertSame($expectedLinkType, array_values($result->getSoftReferences())[0]->substitution?->linkType);
    }

    public static function systemResourceLinksAreReferencedByTheirIdentifierDataProvider(): iterable
    {
        yield 'EXT: identifier' => [
            'file:EXT:core/Resources/Public/Icons/Extension.svg',
            'file:EXT:core/Resources/Public/Icons/Extension.svg',
        ];
        yield 'PKG: identifier' => [
            'file:PKG:typo3/cms-core:Resources/Public/Icons/Extension.svg',
            'file:PKG:typo3/cms-core:Resources/Public/Icons/Extension.svg',
        ];
        yield 'EXT: identifier with target' => [
            'file:EXT:core/Resources/Public/Icons/Extension.svg _blank',
            'file:EXT:core/Resources/Public/Icons/Extension.svg',
        ];
    }

    #[DataProvider('systemResourceLinksAreReferencedByTheirIdentifierDataProvider')]
    #[Test]
    public function systemResourceLinksAreReferencedByTheirIdentifier(string $content, string $expectedTokenValue): void
    {
        $result = $this->get(TypolinkSoftReferenceParser::class)->parse('tt_content', 'header_link', 1, $content);

        self::assertTrue($result->hasMatched());
        $element = array_values($result->toArray())[0];
        self::assertSame('string', $element['subst']['type']);
        self::assertSame($expectedTokenValue, $element['subst']['tokenValue']);
    }
}
