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

namespace TYPO3\CMS\Install\Tests\Unit\ExtensionScanner\Php\Matcher;

use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Install\ExtensionScanner\Php\Matcher\MethodCallArgumentValueMatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MethodCallArgumentValueMatcherTest extends UnitTestCase
{
    #[Test]
    public function hitsFromFixtureAreFound(): void
    {
        $parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 2));
        $fixtureFile = __DIR__ . '/Fixtures/MethodCallArgumentValueMatcherFixture.php';
        $statements = $parser->parse((string)file_get_contents($fixtureFile));
        self::assertIsArray($statements, 'Code could not be parsed.');

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());

        $configuration = [
            'TYPO3\CMS\Backend\Clipboard\Clipboard->confirmMsgString' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'argOld',
                    ],
                ],
                'restFiles' => [
                    'Breaking-80700-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\Backend\Clipboard\Clipboard->confirmMsgInt' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 13,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80701-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\Backend\Clipboard\Clipboard->confirmMsgFloat' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 13.37,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80702-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\GeneralUtility::confirmMsgString' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'argOld',
                    ],
                ],
                'restFiles' => [
                    'Breaking-80710-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\GeneralUtility::confirmMsgInt' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 13,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80711-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\GeneralUtility::confirmMsgFloat' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 13.37,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80712-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\GeneralUtility::confirmMsgMultiple' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'string',
                    ],
                    [
                        'argumentIndex' => 1,
                        'argumentValue' => 42,
                    ],
                    [
                        'argumentIndex' => 2,
                        'argumentValue' => 13.37,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80712-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
            'TYPO3\CMS\GeneralUtility::confirmMsgMultipleNotAllMatched' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'string',
                    ],
                    [
                        'argumentIndex' => 1,
                        'argumentValue' => 99,
                    ],
                    [
                        'argumentIndex' => 2,
                        'argumentValue' => 12.34,
                    ],
                ],
                'restFiles' => [
                    'Breaking-80712-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
        ];
        $subject = new MethodCallArgumentValueMatcher($configuration);
        $traverser->addVisitor($subject);
        $traverser->traverse($statements);
        $expectedHitLineNumbers = [
            28,
            31,
            34,
            37,
            40,
            43,
            48,
            51,
            54,
            57,
            60,
            63,
            66,
        ];
        $actualHitLineNumbers = [];
        foreach ($subject->getMatches() as $hit) {
            $actualHitLineNumbers[] = $hit['line'];
        }
        self::assertEquals($expectedHitLineNumbers, $actualHitLineNumbers);
    }

    #[Test]
    public function matchIsIgnoredIfIgnoreFileIsSet(): void
    {
        $phpCode = <<<'EOC'
<?php
/**
 * Some comment
 * @extensionScannerIgnoreFile This file is ignored
 */
class foo
{
    public function aTest()
    {
        // This valid match should not match since the entire file is ignored
        $foo->confirmMsg('argOld');
    }
}
EOC;

        $parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 2));
        $statements = $parser->parse($phpCode);
        self::assertIsArray($statements, 'Code could not be parsed.');

        $traverser = new NodeTraverser();
        $configuration = [
            'TYPO3\CMS\Backend\Clipboard\Clipboard->confirmMsg' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'argOld',
                    ],
                ],
                'restFiles' => [
                    'Breaking-80700-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
        ];
        $subject = new MethodCallArgumentValueMatcher($configuration);
        $traverser->addVisitor($subject);
        $traverser->traverse($statements);

        self::assertEmpty($subject->getMatches());
    }

    /**
     * Regression test for issue #108413: dynamic method calls must not crash
     */
    #[Test]
    public function dynamicMethodCallDoesNotCrash(): void
    {
        $phpCode = <<<'EOC'
<?php
class foo
{
    public function aTest()
    {
        $foo->{$this->getMethod()}('argOld');
    }
}
EOC;

        $parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 2));
        $statements = $parser->parse($phpCode);
        self::assertIsArray($statements, 'Code could not be parsed.');

        $traverser = new NodeTraverser();
        $configuration = [
            'TYPO3\CMS\Backend\Clipboard\Clipboard->confirmMsg' => [
                'argumentMatches' => [
                    [
                        'argumentIndex' => 0,
                        'argumentValue' => 'argOld',
                    ],
                ],
                'restFiles' => [
                    'Breaking-80700-DeprecatedFunctionalityRemoved.rst',
                ],
            ],
        ];
        $subject = new MethodCallArgumentValueMatcher($configuration);
        $traverser->addVisitor($subject);
        $traverser->traverse($statements);

        // Must not crash and should return no matches for dynamic calls
        self::assertEmpty($subject->getMatches());
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function shippedConfigurationMatchesPluginTypeArgumentDataProvider(): array
    {
        return [
            'configurePlugin() with list_type as fifth argument' => [
                '\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin("Ext", "Plugin", [], [], "list_type");',
                ['strong'],
            ],
            'configurePlugin() with CType as fifth argument' => [
                '\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin("Ext", "Plugin", [], [], "CType");',
                [],
            ],
            'configurePlugin() without fifth argument' => [
                '\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin("Ext", "Plugin", [], []);',
                [],
            ],
            'addPlugin() with list_type as second argument' => [
                '\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPlugin([], "list_type", "ext");',
                ['strong'],
            ],
            'addPlugin() with CType as second argument' => [
                '\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPlugin([], "CType", "ext");',
                [],
            ],
            'addPlugin() without second argument' => [
                '\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPlugin([]);',
                [],
            ],
        ];
    }

    /**
     * @param list<string> $expectedIndicators
     */
    #[Test]
    #[DataProvider('shippedConfigurationMatchesPluginTypeArgumentDataProvider')]
    public function shippedConfigurationMatchesPluginTypeArgument(string $phpCode, array $expectedIndicators): void
    {
        $parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 5));
        $statements = $parser->parse('<?php ' . $phpCode);
        self::assertIsArray($statements, 'Code could not be parsed.');

        $subject = new MethodCallArgumentValueMatcher(
            require dirname(__DIR__, 5) . '/Configuration/ExtensionScanner/Php/MethodCallArgumentValueMatcher.php'
        );
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $traverser->addVisitor($subject);
        $traverser->traverse($statements);

        self::assertSame($expectedIndicators, array_column($subject->getMatches(), 'indicator'));
    }
}
