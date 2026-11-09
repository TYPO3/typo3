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

namespace TYPO3\CMS\Lowlevel\Inspector\Tui;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableTree;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowserResult;
use TYPO3\CMS\Core\Console\TreeBrowser\TreeBrowserInterface;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Lowlevel\Inspector\DataNormalizer;
use TYPO3\CMS\Lowlevel\Inspector\LabelResolver;

/**
 * The interactive tree browser of EXT:lowlevel: one level per screen, search, a
 * preview of the selection and its value in full, drawn by a Terminal.
 *
 * @internal
 */
final readonly class Browser implements TreeBrowserInterface
{
    public function __construct(
        private BrowserView $view,
        private TerminalFactory $terminalFactory,
        private DataNormalizer $dataNormalizer,
        private LabelResolver $labelResolver,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function problem(InputInterface $input, OutputInterface $output, string $alternative = ''): ?string
    {
        $problem = $this->terminalFactory->problem($input, $output);
        return $problem === null ? null : trim($problem . ' ' . $alternative);
    }

    public function run(BrowsableTree $tree, InputInterface $input, OutputInterface $output, array $start = [], bool $labels = false, string $language = 'en'): ?BrowserResult
    {
        $languageService = $this->languageServiceFactory->create($language);
        $translateLabels = fn(mixed $data): mixed => $this->labelResolver->resolve($data, $languageService);
        $state = new BrowserState(new NormalizedTree($tree, $this->dataNormalizer, $translateLabels), $labels);
        $state->open($start);

        $terminal = $this->terminalFactory->create($input, $output);
        try {
            $terminal->open();
            while (!$state->isFinished()) {
                [$width, $height] = $terminal->size();
                $state->setViewport(
                    $this->view->listRows($width, $height),
                    $this->view->valueRows($height),
                    $this->view->valueLineCount($state, $width)
                );
                // Drawing loads the preview of the selection, which can take a moment for large data.
                if (!$terminal->hasPendingInput()) {
                    $terminal->draw($this->view->render($state, $width, $height));
                }
                $key = $terminal->readKey();
                if ($key === Key::Suspend) {
                    $terminal->suspend();
                    continue;
                }
                $state->handle($key);
            }
        } finally {
            $terminal->close();
        }
        return $state->isInterrupted() ? null : new BrowserResult($state->selectedPath(), $state->labels());
    }
}
