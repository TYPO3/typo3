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

namespace TYPO3\CMS\Core\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Attribute\AsNonSchedulableCommand;
use TYPO3\CMS\Core\Console\TreeBrowser\TreeBrowserInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Command for showing the configuration of a site
 */
#[AsCommand('site:show', 'Shows the configuration of the specified site.')]
#[AsNonSchedulableCommand]
class SiteShowCommand extends Command
{
    public function __construct(
        protected readonly SiteFinder $siteFinder,
        private readonly TreeBrowserInterface $browser,
        private readonly SiteConfigurationTree $configurationTree,
    ) {
        parent::__construct();
    }

    /**
     * Defines the allowed options for this command
     */
    protected function configure(): void
    {
        $this->addArgument(
            'identifier',
            InputArgument::OPTIONAL,
            'The identifier of the site, optional with --interactive',
            null,
            function (): array {
                return array_keys($this->siteFinder->getAllSites());
            }
        );
        $this->addOption(
            'interactive',
            'i',
            InputOption::VALUE_NONE,
            'Browse the configuration of all sites in the terminal (needs typo3/cms-lowlevel), the selected part is printed as YAML when leaving with q'
        );
    }

    /**
     * Shows the configuration of a site
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $identifier = $input->getArgument('identifier');
        if ($input->getOption('interactive')) {
            return $this->browse($identifier, $input, $output, $io);
        }
        if ($identifier === null) {
            $io->getErrorStyle()->error('Not enough arguments (missing: "identifier").');
            return Command::FAILURE;
        }
        $site = $this->siteFinder->getSiteByIdentifier($identifier);
        $io->title('Site configuration for ' . $identifier);
        $io->block(Yaml::dump($site->getConfiguration(), 4));
        return Command::SUCCESS;
    }

    private function browse(?string $identifier, InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $problem = $this->browser->problem($input, $output, 'Leave out --interactive to print the configuration of one site.');
        if ($problem !== null) {
            $io->getErrorStyle()->error($problem);
            return Command::INVALID;
        }
        if ($identifier !== null) {
            $this->siteFinder->getSiteByIdentifier($identifier);
        }
        $sites = $this->siteFinder->getAllSites();
        if ($sites === []) {
            $io->getErrorStyle()->warning('No site configured.');
            return Command::SUCCESS;
        }
        $tree = $this->configurationTree->create($sites);
        $result = $this->browser->run($tree, $input, $output, $identifier === null ? [] : [$identifier]);
        if ($result === null) {
            return TreeBrowserInterface::EXIT_INTERRUPTED;
        }
        $output->writeln($this->configurationTree->dump($tree, $result->path), OutputInterface::OUTPUT_RAW);
        return Command::SUCCESS;
    }
}
