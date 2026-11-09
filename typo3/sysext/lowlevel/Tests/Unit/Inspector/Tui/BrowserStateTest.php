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

namespace TYPO3\CMS\Lowlevel\Tests\Unit\Inspector\Tui;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Lowlevel\Inspector\DataNormalizer;
use TYPO3\CMS\Lowlevel\Inspector\ResolvedLabel;
use TYPO3\CMS\Lowlevel\Inspector\Tui\BrowserMode;
use TYPO3\CMS\Lowlevel\Inspector\Tui\BrowserState;
use TYPO3\CMS\Lowlevel\Inspector\Tui\Key;
use TYPO3\CMS\Lowlevel\Inspector\Tui\NormalizedTree;
use TYPO3\CMS\Lowlevel\Tests\Unit\Inspector\Tui\Fixtures\TestTree;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BrowserStateTest extends UnitTestCase
{
    private static function state(TestTree $tree, bool $labels = false, ?\Closure $translate = null): BrowserState
    {
        return new BrowserState(new NormalizedTree($tree, new DataNormalizer(), $translate ?? static fn(mixed $data): mixed => $data), $labels);
    }

    /**
     * @return list<BrowsableEntry>
     */
    private static function entries(): array
    {
        return [
            new BrowsableEntry('alpha', 'Alpha provider', 'Core'),
            new BrowsableEntry('beta', 'Beta provider', 'Core'),
            new BrowsableEntry('broken', 'Broken provider', 'Other'),
        ];
    }

    private static function createState(bool $labels = false): BrowserState
    {
        $data = [
            'alpha' => [
                'ctrl' => ['title' => 'LLL:x:title', 'label' => 'header'],
                'columns' => [
                    'header' => ['label' => 'Header', 'config' => ['type' => 'input', 'eval' => 'trim']],
                    'bodytext' => ['config' => ['eval' => 'trim']],
                ],
                'list' => ['a', 'b'],
                'text' => "one\ntwo\nthree\e[31m",
            ],
            'beta' => array_combine(array_map(static fn(int $i): string => 'k' . $i, range(0, 29)), range(0, 29)),
        ];
        $load = static function (string $identifier) use ($data): mixed {
            if ($identifier === 'broken') {
                throw new \RuntimeException('it requires a web request', 1794300001);
            }
            return $data[$identifier];
        };
        $translate = static function (mixed $data): mixed {
            if (is_array($data) && ($data['ctrl']['title'] ?? null) === 'LLL:x:title') {
                $data['ctrl']['title'] = new ResolvedLabel('Title', 'LLL:x:title');
            }
            return $data;
        };
        return self::state(new TestTree('Providers', self::entries(), $load), $labels, $translate);
    }

    /**
     * @param list<Key|string> $keys
     */
    private function press(BrowserState $state, array $keys): void
    {
        foreach ($keys as $key) {
            $state->handle($key);
        }
    }

    #[Test]
    public function topLevelListsProvidersWithGroupHeadings(): void
    {
        self::assertSame(
            [
                ['label' => 'Core', 'index' => null],
                ['label' => 'alpha', 'index' => 0],
                ['label' => 'beta', 'index' => 1],
                ['label' => 'Other', 'index' => null],
                ['label' => 'broken', 'index' => 2],
            ],
            self::createState()->rows()
        );
    }

    #[Test]
    public function goingOutSelectsTheEntryYouCameFrom(): void
    {
        $state = self::createState();
        $this->press($state, ['j', Key::Up, Key::Right, 'j', 'l']);
        self::assertSame(['alpha', 'columns'], $state->path());
        $state->handle(Key::Left);
        self::assertSame(['alpha'], $state->path());
        self::assertSame('columns', $state->selectedKey());
        $state->handle('h');
        self::assertTrue($state->isTopLevel());
        self::assertSame('alpha', $state->selectedKey());
    }

    #[Test]
    public function selectedProviderOnTheTopLevelOffersItsDataOrItsError(): void
    {
        $state = self::createState();
        self::assertSame(['ctrl', 'columns', 'list', 'text'], array_keys($state->selectedValue()));
        self::assertNull($state->selectedError());
        $state->handle('G');
        self::assertNull($state->selectedValue());
        self::assertSame('it requires a web request', $state->selectedError());
    }

    #[Test]
    public function failingProviderShowsAMessageAndStaysOnTheList(): void
    {
        $state = self::createState();
        $this->press($state, ['G', Key::Enter]);
        self::assertTrue($state->isTopLevel());
        self::assertStringContainsString('it requires a web request', (string)$state->message());
        $state->handle('j');
        self::assertNull($state->message());
    }

    #[Test]
    public function openSelectsASingleValueInItsLevel(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'columns', 'header', 'label']);
        self::assertSame(['alpha', 'columns', 'header'], $state->path());
        self::assertSame('label', $state->selectedKey());
        $state->open(['alpha', 'list', '1']);
        self::assertSame(['alpha', 'list'], $state->path());
        self::assertSame(1, $state->selectedKey());
    }

    #[Test]
    public function singleValueOpensInTheValueViewAndEscapeClosesIt(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'text']);
        $state->handle(Key::Enter);
        self::assertSame(BrowserMode::Value, $state->mode());
        $state->handle(Key::Escape);
        self::assertSame(BrowserMode::List, $state->mode());
        self::assertFalse($state->isFinished());
    }

    #[Test]
    public function searchWalksTheHitsBelowTheLevelInTreeOrder(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'columns']);
        $this->press($state, ['/', 'T', 'r', 'i', 'x', Key::Backspace, 'm', Key::Enter]);
        self::assertSame('Trim', $state->searchTerm());
        self::assertSame(2, $state->hitCount());
        self::assertSame(['alpha', 'columns', 'header', 'config'], $state->path());
        self::assertSame('eval', $state->selectedKey());
        $state->handle('n');
        self::assertSame(['alpha', 'columns', 'bodytext', 'config'], $state->path());
        $state->handle('n');
        self::assertSame(['alpha', 'columns', 'header', 'config'], $state->path());
        $state->handle('N');
        self::assertSame(1, $state->hit());
        $state->handle(Key::Escape);
        self::assertSame('', $state->searchTerm());
    }

    #[Test]
    public function searchOnTheTopLevelCoversAllProvidersAndSkipsFailingOnes(): void
    {
        $state = self::createState();
        $this->press($state, ['/', 'k', '2', '9', Key::Enter]);
        self::assertSame(1, $state->hitCount());
        self::assertSame(['beta'], $state->path());
        self::assertSame('k29', $state->selectedKey());
    }

    #[Test]
    public function searchWithoutMatchKeepsThePlace(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'ctrl']);
        $this->press($state, ['/', 'z', 'z', Key::Enter]);
        self::assertSame(['alpha', 'ctrl'], $state->path());
        self::assertSame('No match for "zz".', $state->message());
        self::assertSame('', $state->searchTerm());
    }

    #[Test]
    public function searchInputTakesEveryCharacterAndEscapeCancelsIt(): void
    {
        $state = self::createState();
        $this->press($state, ['/', 'q', 'L', '?']);
        self::assertSame('qL?', $state->searchInput());
        self::assertFalse($state->isFinished());
        $state->handle(Key::Escape);
        self::assertSame(BrowserMode::List, $state->mode());
    }

    #[Test]
    public function toggleLabelsChangesValuesAndRecomputesTheSearch(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'ctrl', 'title']);
        self::assertSame('LLL:x:title', $state->selectedValue());
        $this->press($state, ['/', 'l', 'l', 'l', ':', Key::Enter]);
        self::assertSame(1, $state->hitCount());
        $state->handle('L');
        self::assertTrue($state->labels());
        self::assertEquals(new ResolvedLabel('Title', 'LLL:x:title'), $state->selectedValue());
        self::assertSame('', $state->searchTerm());
        self::assertSame('No match for "lll:" any more.', $state->message());
    }

    #[Test]
    public function pagingFollowsTheViewport(): void
    {
        $state = self::createState();
        $state->open(['beta']);
        $state->setViewport(10, 10, 0);
        $state->handle(Key::PageDown);
        $state->setViewport(10, 10, 0);
        self::assertSame(10, $state->selected());
        self::assertSame(1, $state->offset());
        $state->handle('G');
        $state->setViewport(10, 10, 0);
        self::assertSame(29, $state->selected());
        self::assertSame(20, $state->offset());
        $state->handle(Key::Home);
        $state->setViewport(10, 10, 0);
        self::assertSame(0, $state->offset());
    }

    #[Test]
    public function valueViewScrollsWithinItsLines(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'text']);
        $state->handle('l');
        $state->setViewport(5, 5, 12);
        $state->handle(' ');
        self::assertSame(5, $state->valueOffset());
        $this->press($state, [Key::PageDown, Key::PageDown]);
        self::assertSame(7, $state->valueOffset());
        $state->handle('g');
        self::assertSame(0, $state->valueOffset());
    }

    #[Test]
    public function helpReturnsToTheViewItWasOpenedFrom(): void
    {
        $state = self::createState();
        $state->open(['alpha', 'text']);
        $this->press($state, [Key::Enter, '?']);
        self::assertSame(BrowserMode::Help, $state->mode());
        $state->handle('x');
        self::assertSame(BrowserMode::Value, $state->mode());
    }

    #[Test]
    public function selectedPathEndsWithTheSelectedEntry(): void
    {
        $state = self::createState();
        self::assertSame(['alpha'], $state->selectedPath());
        $state->open(['alpha', 'list', '1']);
        self::assertSame(['alpha', 'list', 1], $state->selectedPath());
    }

    #[Test]
    public function qQuitsAndCtrlCInterrupts(): void
    {
        $state = self::createState();
        $state->handle('q');
        self::assertTrue($state->isFinished());
        self::assertFalse($state->isInterrupted());
        $state = self::createState();
        $state->handle(Key::Interrupt);
        self::assertTrue($state->isInterrupted());
    }

    #[Test]
    public function topLevelWithoutGroupsHasNoHeadings(): void
    {
        $tree = new TestTree('Sites', [new BrowsableEntry('main'), new BrowsableEntry('blog')], static fn(): array => ['base' => '/']);
        $state = self::state($tree, false);
        self::assertSame([['label' => 'main', 'index' => 0], ['label' => 'blog', 'index' => 1]], $state->rows());
        self::assertSame('Sites', $state->title());
        self::assertSame('', $state->selectedEntryLabel());
    }

    #[Test]
    public function labelsStayOffWhenTheTreeHasNone(): void
    {
        $tree = new TestTree('Sites', [new BrowsableEntry('main')], static fn(): array => ['base' => '/'], false);
        $state = self::state($tree, true);
        self::assertFalse($state->labels());
        $state->handle('L');
        self::assertFalse($state->labels());
        self::assertFalse($state->supportsLabels());
    }
}
