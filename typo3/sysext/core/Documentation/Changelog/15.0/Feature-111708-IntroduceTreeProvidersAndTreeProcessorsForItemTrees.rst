..  include:: /Includes.rst.txt

..  _feature-111708-1795606735:

==============================================================================
Feature: #111708 - Introduce tree providers and tree processors for item trees
==============================================================================

See :issue:`111708`

Description
===========

Trees of fields of type `select` with `renderType` `selectTree`, and of fields
of type `category`, can now be built with two new TCA options:

:php:`treeProvider`
    A service delivering the nodes of the tree, for example from a remote
    service or from records that are not stored in a database table.

:php:`treeProcessors`
    Services adjusting the nodes of the tree for this field, for example to
    filter, re-root or relabel the database tree of the `foreign_table`.
    Processors are ordered by their array key and can receive
    `parameters`, like :php:`itemsProcessors`.

A tree provider implements
:php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface`.
It receives a
:php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext` and
returns the nodes of the tree as
:php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes`. Each
:php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode` holds its
identifier, which is the value stored when the node is selected, the
identifier of its parent node, a label, an icon and whether it can be
selected.

A tree processor implements
:php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProcessorInterface`.
It receives the nodes, the context and its parameters, and returns the
adjusted nodes. :php-short:`\TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes`
is immutable and offers tree operations such as :php:`filter()`, which
removes nodes together with their descendants, :php:`map()`,
:php:`withRoots()`, :php:`ancestorsOf()` and :php:`descendantsOf()`.

The interfaces and the classes describing the tree are part of EXT:core, in
the namespace :php:`\TYPO3\CMS\Core\DataHandling\ItemTree`, next to the
items processors. They describe the item tree of a field independent of
FormEngine, so the same providers can later serve other consumers than the
tree rendered in the backend, for example when evaluating the values of a
field.

A field with processors but without tree provider gets its nodes from
:php-short:`\TYPO3\CMS\Backend\Form\ItemTree\DatabaseItemTreeProvider`,
which builds the tree of the `foreign_table` from `treeConfig.parentField`
or `treeConfig.childrenField`, including the category mounts of backend
users for trees of `sys_category`: a starting point, or the root node if
there are none, which is neither a category mount nor below one only keeps
the mounted categories inside it and cannot be selected. Of several starting
points, one without such a mount is removed. Other tree providers can inject
it and build on its result.

Providers and processors only deliver and adjust nodes. TYPO3 applies the
`treeConfig` options of the field to the result: the starting points,
including page TSconfig, site settings and markers, `appearance.maxLevels`,
`appearance.nonSelectableLevels` and the current selection. Static `items`
of the field are shown before the tree, as before.

Several starting points are shown as several root nodes, instead of below a
virtual root node labelled with the title of the table, and a node is shown
once, even if several starting points contain it. As before, these root nodes
are level `1` of `appearance.nonSelectableLevels`, so existing configurations
keep working when tree processors are added to a field.

Tree providers and processors are services: dependencies are injected into
their constructor, and the same instance serves all fields and records. If
the field has a `foreign_table`, the context holds its records in
:php:`$context->availableRows`, already overlaid for the current workspace
and filtered by `foreign_table_where`, page TSconfig and permissions.

The values of a field with a tree provider are kept as they are stored, and
the field is shown even if FormEngine cannot see any item when the form is
opened, because the tree is only loaded afterwards.

Example
=======

..  code-block:: php
    :caption: EXT:my_extension/Configuration/TCA/Overrides/tt_content.php

    use MyVendor\MyExtension\Tree\RegionTreeProvider;
    use MyVendor\MyExtension\Tree\StorageFolderCategories;

    $GLOBALS['TCA']['tt_content']['columns']['tx_myextension_region'] = [
        'label' => 'Region',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectTree',
            'treeProvider' => RegionTreeProvider::class,
        ],
    ];

    $GLOBALS['TCA']['tt_content']['columns']['categories']['config']['treeProcessors'] = [
        100 => [
            'class' => StorageFolderCategories::class,
        ],
    ];

..  code-block:: php
    :caption: EXT:my_extension/Classes/Tree/RegionTreeProvider.php

    namespace MyVendor\MyExtension\Tree;

    use MyVendor\MyExtension\Service\RegionApi;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface;

    final readonly class RegionTreeProvider implements ItemTreeProviderInterface
    {
        public function __construct(private RegionApi $regionApi) {}

        public function getNodes(ItemTreeContext $context): ItemTreeNodes
        {
            $nodes = [];
            foreach ($this->regionApi->findAll() as $region) {
                $nodes[] = new ItemTreeNode(
                    identifier: $region->code,
                    parentIdentifier: $region->parentCode,
                    label: $region->name,
                );
            }
            return ItemTreeNodes::fromIterable($nodes);
        }
    }

..  code-block:: php
    :caption: EXT:my_extension/Classes/Tree/StorageFolderCategories.php

    namespace MyVendor\MyExtension\Tree;

    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
    use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProcessorInterface;

    final readonly class StorageFolderCategories implements ItemTreeProcessorInterface
    {
        public function processNodes(ItemTreeNodes $nodes, ItemTreeContext $context, array $parameters): ItemTreeNodes
        {
            return $nodes->filter(
                static fn(ItemTreeNode $node): bool => $node->identifier === '0'
                    || (int)($context->availableRows[(int)$node->identifier]['pid'] ?? 0) === $context->effectivePid
            );
        }
    }

The field `select_tree_8` in EXT:styleguide shows a tree provider without
database table.

Impact
======

Extensions can provide and adjust trees of select and category fields
without extending any class of the TYPO3 tree implementation. The existing
option `treeConfig.dataProvider` keeps working for fields without tree
provider and tree processors.

The PSR-14 event
:php-short:`\TYPO3\CMS\Core\Tree\Event\ModifyTreeDataEvent` is not
dispatched for fields with a tree provider or tree processors. Listeners
adjusting the tree of such a field need to be turned into a tree processor.

..  index:: Backend, TCA, ext:backend
