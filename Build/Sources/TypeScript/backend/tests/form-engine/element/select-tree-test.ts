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

// Imported for its side effect, the module registers the custom element used below
import '@typo3/backend/form-engine/element/select-tree.js';
import type { SelectTree } from '@typo3/backend/form-engine/element/select-tree.js';
import type { TreeNodeInterface } from '@typo3/backend/tree/tree-node.js';
import { expect } from '@open-wc/testing';
import { stub } from 'sinon';
import type { } from 'mocha';

describe('@typo3/backend/form-engine/element/select-tree', () => {
  let tree: SelectTree;

  const createNode = (identifier: string, name: string, parents: string[]): TreeNodeInterface => {
    return <TreeNodeInterface><unknown>{
      identifier,
      name,
      parents,
      depth: parents.length,
      __parents: parents,
      __treeIdentifier: identifier,
      __processed: true,
      __hidden: false,
      __expanded: false,
    };
  };

  beforeEach((): void => {
    tree = document.createElement('typo3-backend-form-selecttree');
    tree.nodes = [
      createNode('root', 'Root', []),
      createNode('vanilla', 'Vanille', ['root']),
      createNode('syrup', 'Sirup (Vanille)', ['root']),
      createNode('cocoa', 'Kakao', ['root', 'syrup']),
    ];
  });

  const visibleNodes = (): string[] => tree.nodes
    .filter((node: TreeNodeInterface): boolean => node.identifier !== 'root' && !node.__hidden)
    .map((node: TreeNodeInterface): string => node.name);

  it('matches case insensitively', (): void => {
    tree.filter('VANILLE');
    expect(visibleNodes()).to.eql(['Vanille', 'Sirup (Vanille)', 'Kakao']);
  });

  it('treats regular expression meta characters as literal text', (): void => {
    tree.filter('(Vanille)');
    expect(visibleNodes()).to.eql(['Sirup (Vanille)', 'Kakao']);
  });

  it('does not throw on an unbalanced meta character', (): void => {
    expect((): void => tree.filter('(')).to.not.throw();
    expect(visibleNodes()).to.eql(['Sirup (Vanille)', 'Kakao']);
  });

  it('shows all nodes for an empty search term', (): void => {
    tree.filter('');
    expect(visibleNodes()).to.eql(['Vanille', 'Sirup (Vanille)', 'Kakao']);
  });

  it('hides everything when nothing matches', (): void => {
    tree.filter('Erdbeere');
    expect(visibleNodes()).to.eql([]);
  });

  describe('folding of the search term and the node names', () => {
    beforeEach((): void => {
      tree.nodes = [
        createNode('root', 'Root', []),
        createNode('creme', 'Crème brûlée', ['root']),
        createNode('cremeschnitte', 'Cremeschnitte', ['root']),
        createNode('strasse', 'Straße', ['root']),
      ];
    });

    it('matches a name with diacritics when they are not typed', (): void => {
      tree.filter('creme');
      expect(visibleNodes()).to.eql(['Crème brûlée', 'Cremeschnitte']);
    });

    it('matches a name without diacritics when they are typed', (): void => {
      tree.filter('crèm');
      expect(visibleNodes()).to.eql(['Crème brûlée', 'Cremeschnitte']);
    });

    it('matches a Latin letter that does not decompose by its ASCII spelling', (): void => {
      tree.filter('strasse');
      expect(visibleNodes()).to.eql(['Straße']);
    });

    it('ignores a character the reader cannot see in the name', (): void => {
      tree.nodes = [
        createNode('root', 'Root', []),
        createNode('creme', 'Creme\u00adschnitte', ['root']),
      ];
      tree.filter('cremeschnitte');
      expect(visibleNodes()).to.eql(['Creme\u00adschnitte']);
    });

    it('shows the parents of a node matched without its diacritics', (): void => {
      tree.nodes = [
        createNode('root', 'Root', []),
        createNode('sweets', 'Süßwaren', ['root']),
        createNode('creme', 'Crème brûlée', ['root', 'sweets']),
      ];
      tree.filter('creme');
      expect(visibleNodes()).to.eql(['Süßwaren', 'Crème brûlée']);
    });
  });

  describe('selection mode of the tree', () => {
    const renderTree = async (validation: {[key: string]: unknown}): Promise<HTMLElement> => {
      tree.nodes = [];
      tree.settings.validation = validation;
      stub(tree, 'loadData').resolves();
      document.body.append(tree);
      await tree.updateComplete;
      return tree.querySelector<HTMLElement>('[role="tree"]')!;
    };

    afterEach((): void => {
      tree.remove();
    });

    it('is multi-selectable when more than one item may be selected', async (): Promise<void> => {
      const treeElement = await renderTree({ maxItems: 3 });
      expect(treeElement.getAttribute('aria-multiselectable')).to.equal('true');
    });

    it('is single-selectable when only one item may be selected', async (): Promise<void> => {
      const treeElement = await renderTree({ maxItems: 1 });
      expect(treeElement.hasAttribute('aria-multiselectable')).to.equal(false);
    });

    it('exposes no selection state for an unselected item that cannot be selected', async (): Promise<void> => {
      const treeElement = await renderTree({ maxItems: 3 });
      tree.settings.unselectableElements = ['locked', 'lockedChecked'];
      tree.nodes = ['free', 'locked', 'lockedChecked'].map((identifier: string): TreeNodeInterface => ({
        ...createNode(identifier, identifier, []),
        checked: identifier === 'lockedChecked',
        __treeParents: [],
        labels: [],
        statusInformation: [],
      }));
      await tree.updateComplete;

      expect(Array.from(
        treeElement.querySelectorAll('[role="treeitem"]'),
        (element: Element): string|null => element.getAttribute('aria-selected')
      )).to.eql(['false', null, 'true']);
    });
  });
});
