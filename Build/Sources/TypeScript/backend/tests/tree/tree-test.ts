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
import { TreeNodeCommandEnum, type TreeNodeInterface } from '@typo3/backend/tree/tree-node.js';
import { DataTransferTypes } from '@typo3/backend/enum/data-transfer-types.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';
import { spy, stub, type SinonStub } from 'sinon';
import type { } from 'mocha';

class TestTree extends Tree {
  private dragTargetNode: TreeNodeInterface|null = null;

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
