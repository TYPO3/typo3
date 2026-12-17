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

import { expect } from '@open-wc/testing';
import { Tree } from '@typo3/backend/tree/tree.js';
import { TreeNodeCommandEnum, TreeNodePositionEnum, type TreeNodeInterface } from '@typo3/backend/tree/tree-node.js';
import { DataTransferTypes } from '@typo3/backend/enum/data-transfer-types.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import { AjaxResponse } from '@typo3/core/ajax/ajax-response.js';
import Notification from '@typo3/backend/notification.js';
import { spy, stub, useFakeTimers, type SinonFakeTimers, type SinonStub } from 'sinon';
import type { } from 'mocha';

class TestTree extends Tree {
  protected dragTargetNode: TreeNodeInterface|null = null;

  public enhance(nodes: TreeNodeInterface[]): TreeNodeInterface[] {
    return this.enhanceNodes(nodes);
  }

  public showFiltered(searchTerm: string, filteredNodes: TreeNodeInterface[]): void {
    this.unfilteredNodes = JSON.stringify(this.nodes);
    this.searchTerm = searchTerm;
    this.nodes = this.enhanceNodes(filteredNodes);
  }

  public dragOver(draggingNode: TreeNodeInterface, targetNode: TreeNodeInterface): { nodeDragMode: TreeNodeCommandEnum|null, dropAllowed: boolean } {
    this.draggingNode = draggingNode;
    this.dragTargetNode = targetNode;
    stub(this, 'getElementFromNode').returns(document.createElement('div'));
    const preventDefault = spy();
    const event = {
      dataTransfer: { types: [DataTransferTypes.treenode] },
      target: document.createElement('div'),
      clientY: 0,
      preventDefault,
    } as unknown as DragEvent;
    this.handleNodeDragOver(event);
    return { nodeDragMode: this.nodeDragMode, dropAllowed: preventDefault.called };
  }

  protected override getNodeFromDragEvent(): TreeNodeInterface|null {
    return this.dragTargetNode;
  }
}

customElements.define('typo3-test-storage-tree', TestTree);

/**
 * A tree with sorting, whose node elements have the geometry of rendered nodes:
 * 300px wide and 32px high, the content starting after a padding of 12px and
 * one column of 20px per level, including the column of the node itself.
 */
class SortableTestTree extends TestTree {
  protected override allowNodeSorting: boolean = true;

  public dragOverBottomEdge(draggingNode: TreeNodeInterface, targetNode: TreeNodeInterface, pixelsIntoIndentation: number, direction: 'ltr'|'rtl' = 'ltr'): { target: string|null, position: TreeNodePositionEnum|null, dropAllowed: boolean } {
    this.renderVisibleNodes();
    const container = document.createElement('div');
    container.dir = direction;
    const element = document.createElement('div');
    const content = document.createElement('div');
    content.className = 'node-content';
    element.append(content);
    container.append(element);
    document.body.append(container);

    const contentStart = 12 + (targetNode.depth + 1) * 20;
    stub(element, 'getBoundingClientRect').returns(new DOMRect(0, 0, 300, 32));
    stub(content, 'getBoundingClientRect').returns(direction === 'ltr'
      ? new DOMRect(contentStart, 0, 300 - contentStart, 32)
      : new DOMRect(0, 0, 300 - contentStart, 32));
    stub(this, 'getElementFromNode').returns(element);
    this.draggingNode = draggingNode;
    this.dragTargetNode = targetNode;
    const preventDefault = spy();
    const clientX = direction === 'ltr' ? contentStart - pixelsIntoIndentation : 300 - contentStart + pixelsIntoIndentation;
    this.handleNodeDragOver({
      dataTransfer: { types: [DataTransferTypes.treenode] },
      target: element,
      clientX,
      clientY: 30,
      preventDefault,
    } as unknown as DragEvent);
    container.remove();

    return { target: this.nodeDragTarget?.identifier ?? null, position: this.nodeDragPosition, dropAllowed: preventDefault.called };
  }
}

customElements.define('typo3-test-sortable-tree', SortableTestTree);

describe('file storage tree search', () => {
  it('expands every matching storage root', () => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    tree.searchTerm = 'needle';
    const nodes = [
      { identifier: '1:/', depth: 0, loaded: false, hasChildren: true },
      { identifier: '1:/needle', depth: 1, loaded: true, hasChildren: false },
      { identifier: '2:/', depth: 0, loaded: false, hasChildren: true },
      { identifier: '2:/needle', depth: 1, loaded: true, hasChildren: false },
    ] as unknown as TreeNodeInterface[];

    expect(tree.enhance(nodes).filter(node => node.depth === 0).map(node => node.__expanded))
      .to.deep.equal([true, true]);
  });
});

describe('tree filter reset', () => {
  const createFilteredTree = (beforeFiltering: (tree: TestTree) => void = () => undefined): TestTree => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    tree.nodes = tree.enhance([
      { identifier: '1', depth: 0, loaded: true, hasChildren: true },
      { identifier: '2', depth: 1, loaded: false, hasChildren: true },
      { identifier: '3', depth: 1, loaded: false, hasChildren: false },
    ] as unknown as TreeNodeInterface[]);
    beforeFiltering(tree);
    tree.showFiltered('3', [
      { identifier: '1', depth: 0, loaded: true, hasChildren: true },
      { identifier: '3', depth: 1, loaded: true, hasChildren: false, checked: true },
    ] as unknown as TreeNodeInterface[]);
    return tree;
  };

  it('restores the nodes in the state they had before filtering', async () => {
    const tree = createFilteredTree();
    // Expanding a branch while filtering stores it as expanded, but its children were never loaded
    // into the restored nodes, so the stored status must not decide their state
    stub(tree, 'getNodeStatus').returns({ expanded: true });

    await tree.resetFilter();

    expect(tree.nodes.map(node => [node.identifier, node.__expanded, node.checked === true]))
      .to.deep.equal([['1', true, false], ['2', false, false], ['3', false, true]]);
  });

  it('does not restore a node that was loading when the filter was applied as loading', async () => {
    const tree = createFilteredTree((tree) => {
      tree.nodes[1].__loading = true;
    });

    await tree.resetFilter();

    expect(tree.nodes.map(node => node.__loading)).to.deep.equal([false, false, false]);
  });

  it('updates the tree when a restored node changes', async () => {
    const tree = createFilteredTree();
    await tree.resetFilter();
    const requestUpdate = spy(tree, 'requestUpdate');

    tree.nodes[1].__expanded = true;

    expect(requestUpdate.called).to.equal(true);
  });

  it('does not reset a filter when the tree is refreshed without one', async () => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    stub(tree, 'loadData').resolves();
    const filterReset = spy();
    tree.addEventListener('typo3:tree:filter-reset', filterReset);

    tree.refreshOrFilterTree();
    await new Promise((resolve) => setTimeout(resolve));

    expect(filterReset.called).to.equal(false);
  });
});

describe('tree node drag over', () => {
  // A page moved in a workspace is shown twice: below page 1 at its live position, below page 3 at its moved position
  const createTreeWithMovedPage = (): TestTree => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    tree.nodes = tree.enhance([
      { identifier: '0', depth: 0, loaded: true, hasChildren: true },
      { identifier: '1', depth: 1, loaded: true, hasChildren: true },
      { identifier: '2', depth: 2, loaded: true, hasChildren: false },
      { identifier: '3', depth: 1, loaded: true, hasChildren: true },
      { identifier: '2', depth: 2, loaded: true, hasChildren: false },
    ] as unknown as TreeNodeInterface[]);
    return tree;
  };

  it('refuses dropping a node onto another node of the same record', () => {
    const tree = createTreeWithMovedPage();

    expect(tree.dragOver(tree.nodes[4], tree.nodes[2])).to.deep.equal({ nodeDragMode: null, dropAllowed: false });
  });

  it('allows dropping a node into a node of another record', () => {
    const tree = createTreeWithMovedPage();

    expect(tree.dragOver(tree.nodes[4], tree.nodes[1])).to.deep.equal({ nodeDragMode: TreeNodeCommandEnum.MOVE, dropAllowed: true });
  });
});

describe('tree node drop after an ancestor', () => {
  let clock: SinonFakeTimers;

  beforeEach(() => {
    clock = useFakeTimers();
  });

  afterEach(() => {
    clock.restore();
  });

  // 0 > 1 > [1a, 1b > [1b1]], 2
  const createTree = (expandLastChild: boolean): SortableTestTree => {
    const tree = document.createElement('typo3-test-sortable-tree') as SortableTestTree;
    tree.nodes = tree.enhance([
      { identifier: '0', depth: 0, loaded: true, hasChildren: true },
      { identifier: '1', depth: 1, loaded: true, hasChildren: true },
      { identifier: '1a', depth: 2, loaded: true, hasChildren: false },
      { identifier: '1b', depth: 2, loaded: true, hasChildren: true },
      { identifier: '1b1', depth: 3, loaded: true, hasChildren: false },
      { identifier: '2', depth: 1, loaded: true, hasChildren: false },
    ] as unknown as TreeNodeInterface[]);
    tree.nodes[1].__expanded = true;
    tree.nodes[3].__expanded = expandLastChild;
    return tree;
  };
  const node = (tree: SortableTestTree, identifier: string): TreeNodeInterface => tree.nodes.find((node) => node.identifier === identifier)!;

  it('drops after the node with the cursor in the column of the node itself', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 15))
      .to.deep.equal({ target: '1b', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('drops after the parent with the cursor in the column of the parent', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 25))
      .to.deep.equal({ target: '1', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('drops no further up than the level of the next node', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 60))
      .to.deep.equal({ target: '1', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('drops after a node followed by a sibling, wherever the cursor is', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1a'), 60))
      .to.deep.equal({ target: '1a', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('keeps a collapsed node closed while the cursor rests on its bottom edge', () => {
    const tree = createTree(false);

    tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 25);
    clock.tick(1000);

    expect(node(tree, '1b').__expanded).to.equal(false);
  });

  it('opens a collapsed root node while the cursor rests on its bottom edge', () => {
    const tree = createTree(false);
    node(tree, '0').__expanded = false;

    tree.dragOverBottomEdge(node(tree, '2'), node(tree, '0'), 0);
    clock.tick(1000);

    expect(node(tree, '0').__expanded).to.equal(true);
  });

  it('drops into an expanded node at its bottom edge', () => {
    const tree = createTree(true);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 25))
      .to.deep.equal({ target: '1b', position: TreeNodePositionEnum.INSIDE, dropAllowed: true });
  });

  it('drops the dragged expanded node after its parent', () => {
    const tree = createTree(true);

    expect(tree.dragOverBottomEdge(node(tree, '1b'), node(tree, '1b'), 25))
      .to.deep.equal({ target: '1', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('does not drop the dragged node after itself', () => {
    const tree = createTree(true);

    expect(tree.dragOverBottomEdge(node(tree, '1b'), node(tree, '1b'), 15))
      .to.deep.equal({ target: null, position: null, dropAllowed: false });
  });

  it('drops after the node in right-to-left layouts with the cursor in the column of the node itself', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 15, 'rtl'))
      .to.deep.equal({ target: '1b', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });

  it('drops after the parent in right-to-left layouts with the cursor in the column of the parent', () => {
    const tree = createTree(false);

    expect(tree.dragOverBottomEdge(node(tree, '2'), node(tree, '1b'), 25, 'rtl'))
      .to.deep.equal({ target: '1', position: TreeNodePositionEnum.AFTER, dropAllowed: true });
  });
});

describe('tree data loading', () => {
  let tree: TestTree;
  let getStub: SinonStub;
  let notificationStub: SinonStub;

  beforeEach(() => {
    tree = document.createElement('typo3-test-storage-tree') as TestTree;
    tree.settings = { ...tree.settings, dataUrl: '/typo3/ajax/test/tree/fetchData' };
    getStub = stub(AjaxRequest.prototype, 'get');
    notificationStub = stub(Notification, 'error');
  });

  afterEach(() => {
    getStub.restore();
    notificationStub.restore();
  });

  it('does not show a notification when the data request has been aborted', async () => {
    getStub.rejects(new DOMException('The user aborted a request.', 'AbortError'));

    expect(await tree.fetchData()).to.deep.equal([]);
    expect(notificationStub.called).to.equal(false);
  });

  it('shows a notification when the data request fails', async () => {
    getStub.rejects(new TypeError('Failed to fetch'));

    expect(await tree.fetchData()).to.deep.equal([]);
    expect(notificationStub.calledOnce).to.equal(true);
  });

  it('shows a different message for a JavaScript error than for a failed server response', async () => {
    getStub.onFirstCall().rejects(new TypeError('Failed to fetch'));
    getStub.onSecondCall().rejects(new AjaxResponse(new Response('', { status: 500 })));

    await tree.fetchData();
    await tree.fetchData();
    expect(notificationStub.firstCall.args[1]).to.not.equal(notificationStub.secondCall.args[1]);
  });

  it('shows the status of a failed server response in the title', async () => {
    getStub.rejects(new AjaxResponse(new Response('', { status: 500, statusText: 'Internal Server Error' })));

    await tree.fetchData();
    expect(notificationStub.firstCall.args[0]).to.contain('500');
  });
});

describe('tree focus after the nodes were replaced', () => {
  const createNodes = (tree: TestTree): TreeNodeInterface[] => tree.enhance([
    { identifier: '1', depth: 0, loaded: true, hasChildren: true },
    { identifier: '2', depth: 1, loaded: true, hasChildren: false },
    { identifier: '3', depth: 1, loaded: true, hasChildren: false },
  ] as unknown as TreeNodeInterface[]);

  const getTabStops = (tree: TestTree): string[] => Array.from(tree.querySelectorAll<HTMLElement>('[role="treeitem"][tabindex="0"]'))
    .map(element => element.dataset.id ?? '');

  it('keeps the tab stop on the focused tree item', async () => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    stub(tree, 'getNodeStatus').returns({ expanded: true });
    tree.nodes = createNodes(tree);
    document.body.append(tree);
    await tree.updateComplete;
    await tree.focusNode(tree.nodes[1]);
    await tree.updateComplete;

    tree.nodes = createNodes(tree);
    await tree.updateComplete;

    expect(getTabStops(tree)).to.deep.equal(['2']);
    tree.remove();
  });
});

describe('tree item selection state', () => {
  const getSelectionStates = (tree: TestTree): Record<string, string|null> => Object.fromEntries(
    Array.from(tree.querySelectorAll<HTMLElement>('[role="treeitem"]'))
      .map(element => [element.dataset.id ?? '', element.getAttribute('aria-selected')])
  );

  const selectNode = async (tree: TestTree, node: TreeNodeInterface): Promise<void> => {
    tree.selectNode(node, false);
    tree.requestUpdate();
    await tree.updateComplete;
  };

  it('exposes the selected tree item with aria-selected', async () => {
    const tree = document.createElement('typo3-test-storage-tree') as TestTree;
    stub(tree, 'getNodeStatus').returns({ expanded: true });
    tree.nodes = tree.enhance([
      { identifier: '1', depth: 0, loaded: true, hasChildren: true },
      { identifier: '2', depth: 1, loaded: true, hasChildren: false },
      { identifier: '3', depth: 1, loaded: true, hasChildren: false },
    ] as unknown as TreeNodeInterface[]);
    document.body.append(tree);
    await tree.updateComplete;

    expect(getSelectionStates(tree)).to.deep.equal({ '1': 'false', '2': 'false', '3': 'false' });

    await selectNode(tree, tree.nodes[1]);
    expect(getSelectionStates(tree)).to.deep.equal({ '1': 'false', '2': 'true', '3': 'false' });

    await selectNode(tree, tree.nodes[2]);
    expect(getSelectionStates(tree)).to.deep.equal({ '1': 'false', '2': 'false', '3': 'true' });
    tree.remove();
  });
});
