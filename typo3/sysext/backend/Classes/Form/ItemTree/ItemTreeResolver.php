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

namespace TYPO3\CMS\Backend\Form\ItemTree;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProcessorInterface;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface;

/**
 * Resolves the items of a select tree: the nodes of the tree provider configured with
 * the TCA option "treeProvider" - the database tree of the "foreign_table" if there is
 * none - are handed through the "treeProcessors" of the field and then built into items.
 *
 * @internal
 */
final readonly class ItemTreeResolver
{
    /**
     * @param ServiceLocator<ItemTreeProviderInterface> $treeProviders
     * @param ServiceLocator<ItemTreeProcessorInterface> $treeProcessors
     */
    public function __construct(
        #[AutowireLocator(services: 'item_tree.provider')]
        private ServiceLocator $treeProviders,
        #[AutowireLocator(services: 'item_tree.processor')]
        private ServiceLocator $treeProcessors,
        private ItemTreeBuilder $itemTreeBuilder,
    ) {}

    public function hasTreeProvider(array $fieldConfiguration): bool
    {
        return is_string($fieldConfiguration['treeProvider'] ?? null) && $fieldConfiguration['treeProvider'] !== '';
    }

    /**
     * Whether the tree of the field is built by a tree provider instead of the legacy tree data provider.
     */
    public function isResponsibleFor(array $fieldConfiguration): bool
    {
        return $this->hasTreeProvider($fieldConfiguration)
            || (is_array($fieldConfiguration['treeProcessors'] ?? null) && $fieldConfiguration['treeProcessors'] !== []);
    }

    /**
     * @return list<array{identifier: string, name: string, icon: string, overlayIcon: string, depth: int, hasChildren: bool, selectable: bool, checked: bool}>
     */
    public function resolveItems(ItemTreeContext $context): array
    {
        $nodes = $this->getProvider($context)->getNodes($context);
        $processors = $context->fieldConfiguration['treeProcessors'] ?? [];
        ksort($processors);
        foreach ($processors as $key => $processorConfiguration) {
            $processorName = (string)($processorConfiguration['class'] ?? '');
            if (!$this->treeProcessors->has($processorName)) {
                throw new \UnexpectedValueException(
                    sprintf(
                        'The tree processor "%s" with key %s of field "%s" in table "%s" must be a service implementing %s.',
                        $processorName,
                        $key,
                        $context->field,
                        $context->table,
                        ItemTreeProcessorInterface::class
                    ),
                    1796330433
                );
            }
            $nodes = $this->treeProcessors->get($processorName)->processNodes($nodes, $context, $processorConfiguration['parameters'] ?? []);
        }
        return $this->itemTreeBuilder->build($nodes, $context);
    }

    private function getProvider(ItemTreeContext $context): ItemTreeProviderInterface
    {
        $providerName = $this->hasTreeProvider($context->fieldConfiguration)
            ? $context->fieldConfiguration['treeProvider']
            : DatabaseItemTreeProvider::class;
        if (!$this->treeProviders->has($providerName)) {
            throw new \UnexpectedValueException(
                sprintf(
                    'The tree provider "%s" of field "%s" in table "%s" must be a service implementing %s.',
                    $providerName,
                    $context->field,
                    $context->table,
                    ItemTreeProviderInterface::class
                ),
                1795606735
            );
        }
        return $this->treeProviders->get($providerName);
    }
}
