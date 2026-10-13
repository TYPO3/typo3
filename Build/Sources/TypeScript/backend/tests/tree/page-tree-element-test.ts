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
import type { EditablePageTree } from '@typo3/backend/tree/page-tree-element.js';
import { TreeNodeCommandEnum, TreeNodePositionEnum, type TreeNodeInterface } from '@typo3/backend/tree/tree-node.js';
import { ModuleStateStorage } from '@typo3/backend/storage/module-state-storage.js';
import { SeverityEnum } from '@typo3/backend/enum/severity.js';
import Notification from '@typo3/backend/notification.js';
import Viewport from '@typo3/backend/viewport.js';
import { stub, type SinonStub } from 'sinon';
import type { } from 'mocha';

describe('@typo3/backend/tree/page-tree-element: change commands', () => {
  let originalTypo3: typeof window.TYPO3;
  let tree: EditablePageTree;
  let responseBody: { hasErrors: boolean, messages: { title: string, message: string, severity: SeverityEnum }[] };
  let contentUrl: string;
  const stubs: SinonStub[] = [];
  let showMessageStub: SinonStub;
  let errorStub: SinonStub;
  let refreshStub: SinonStub;
  let selectFirstNodeStub: SinonStub;

  const pageNode = { identifier: '23', name: 'Page', depth: 1 } as TreeNodeInterface;

  before(async (): Promise<void> => {
    // Modules imported along with the page tree register themselves on the global TYPO3 object
    window.TYPO3 = window.TYPO3 ?? {} as typeof window.TYPO3;
    await import('@typo3/backend/tree/page-tree-element.js');
  });

  beforeEach((): void => {
    originalTypo3 = window.TYPO3;
    window.TYPO3 = {
      settings: { ajaxUrls: { record_process: '/record-process' } },
    } as unknown as typeof window.TYPO3;
    responseBody = { hasErrors: false, messages: [] };
    contentUrl = '/typo3/module/web/layout?id=23';

    tree = document.createElement('typo3-backend-navigation-component-pagetree-tree');
    stubs.push(stub(window, 'fetch').callsFake(async (): Promise<Response> => {
      return new Response(JSON.stringify(responseBody), { headers: { 'Content-Type': 'application/json' } });
    }));
    stubs.push(stub(tree, 'refreshOrFilterTree'));
    selectFirstNodeStub = stub(tree, 'selectFirstNode');
    stubs.push(selectFirstNodeStub);
    stubs.push(stub(ModuleStateStorage, 'current').returns({ identifier: '1', treeIdentifier: null }));
    stubs.push(stub(Viewport.ContentContainer, 'get').callsFake((): Window => ({ location: { href: new URL(contentUrl, window.location.origin).href } }) as Window));
    refreshStub = stub(Viewport.ContentContainer, 'refresh').resolves();
    stubs.push(refreshStub);
    showMessageStub = stub(Notification, 'showMessage');
    stubs.push(showMessageStub);
    errorStub = stub(Notification, 'error');
    stubs.push(errorStub);
  });

  afterEach((): void => {
    stubs.splice(0).forEach((sinonStub: SinonStub): void => sinonStub.restore());
    window.TYPO3 = originalTypo3;
  });

  const movePage = (): Promise<void> => tree.sendChangeCommand({
    command: TreeNodeCommandEnum.MOVE,
    node: pageNode,
    target: { identifier: '42', name: 'Target', depth: 1 } as TreeNodeInterface,
    position: TreeNodePositionEnum.INSIDE,
  });

  it('refreshes the content area after a page was moved', async (): Promise<void> => {
    await movePage();

    expect(refreshStub.callCount).to.equal(1);
  });

  it('shows the messages of a successful change as notifications', async (): Promise<void> => {
    responseBody.messages = [{ title: 'Moved', message: 'The page was moved', severity: SeverityEnum.ok }];

    await movePage();

    expect(showMessageStub.args.map((args: unknown[]): unknown[] => args.slice(0, 3)))
      .to.deep.equal([['Moved', 'The page was moved', SeverityEnum.ok]]);
  });

  it('shows errors and leaves the content area alone when the change failed', async (): Promise<void> => {
    responseBody = { hasErrors: true, messages: [{ title: 'Denied', message: 'No access', severity: SeverityEnum.error }] };

    await movePage();

    expect(errorStub.args.map((args: unknown[]): unknown[] => args.slice(0, 2))).to.deep.equal([['Denied', 'No access']]);
    expect(showMessageStub.callCount).to.equal(0);
    expect(refreshStub.callCount).to.equal(0);
  });

  it('does not reload an open record edit form', async (): Promise<void> => {
    contentUrl = '/typo3/record/edit?edit[pages][23]=edit';

    await movePage();

    expect(refreshStub.callCount).to.equal(0);
  });

  it('does not reload the content area when the deleted page was selected', async (): Promise<void> => {
    (ModuleStateStorage.current as SinonStub).returns({ identifier: '23', treeIdentifier: null });

    await tree.sendChangeCommand({ command: TreeNodeCommandEnum.DELETE, node: pageNode });

    expect(selectFirstNodeStub.callCount).to.equal(1);
    expect(refreshStub.callCount).to.equal(0);
  });

  it('refreshes the content area when another page was deleted', async (): Promise<void> => {
    await tree.sendChangeCommand({ command: TreeNodeCommandEnum.DELETE, node: pageNode });

    expect(selectFirstNodeStub.callCount).to.equal(0);
    expect(refreshStub.callCount).to.equal(1);
  });
});

describe('page tree drop before a page', () => {
  before(async () => {
    // Modules imported by the page tree register themselves in the global TYPO3 object
    (window as any).TYPO3 ??= {};
    await import('@typo3/backend/tree/page-tree-element.js');
  });

  // 0 > 1 > [2 > [2a, 2b], 3, 4]
  const dropBefore = (identifier: string, targetIdentifier: string, command: TreeNodeCommandEnum = TreeNodeCommandEnum.MOVE): string => {
    const tree = document.createElement('typo3-backend-navigation-component-pagetree-tree');
    tree.nodes = (tree as any).enhanceNodes([
      { identifier: '0', depth: 0, loaded: true, hasChildren: true },
      { identifier: '1', depth: 1, loaded: true, hasChildren: true },
      { identifier: '2', depth: 2, loaded: true, hasChildren: true },
      { identifier: '2a', depth: 3, loaded: true, hasChildren: false },
      { identifier: '2b', depth: 3, loaded: true, hasChildren: false },
      { identifier: '3', depth: 2, loaded: true, hasChildren: false },
      { identifier: '4', depth: 2, loaded: true, hasChildren: false },
    ]);
    tree.nodes.forEach((node) => node.__expanded = node.hasChildren);
    (tree as any).renderVisibleNodes();
    const request = stub(tree as any, 'requestTreeUpdate').resolves({ hasErrors: true, messages: [] });
    const node = (id: string): TreeNodeInterface => tree.nodes.find((node) => node.identifier === id)!;
    tree.sendChangeCommand({
      command,
      node: node(identifier),
      target: node(targetIdentifier),
      position: TreeNodePositionEnum.BEFORE,
    });
    return request.firstCall.args[0] as string;
  };

  it('moves the last subpage after its parent, not into itself', () => {
    expect(dropBefore('2b', '3')).to.equal('cmd[pages][2b][move]=-2');
  });

  it('moves a page after the previous sibling, not into its last visible subpage', () => {
    expect(dropBefore('4', '3')).to.equal('cmd[pages][4][move]=-2');
  });

  it('moves a page into the parent when there is no previous sibling', () => {
    expect(dropBefore('4', '2')).to.equal('cmd[pages][4][move]=1');
  });

  it('skips the moved page when it is the previous sibling', () => {
    expect(dropBefore('3', '4')).to.equal('cmd[pages][3][move]=-2');
  });

  it('copies a page after itself when it is the previous sibling', () => {
    expect(dropBefore('3', '4', TreeNodeCommandEnum.COPY)).to.equal('cmd[pages][3][copy]=-3');
  });
});
