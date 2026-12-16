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

import '@typo3/backend/multi-record-selection-delete-action.js';
import type { ModalElement } from '@typo3/backend/modal.js';
import { expect } from '@open-wc/testing';
import type { } from 'mocha';

describe('@typo3/backend/multi-record-selection-delete-action', (): void => {
  let table: HTMLTableElement;

  const getModalContent = (rows: string[]): string => {
    table = document.createElement('table');
    table.innerHTML = rows
      .map(attributes => `<tr data-multi-record-selection-element="true" ${attributes}><td><input type="checkbox" checked></td></tr>`)
      .join('');
    document.body.append(table);
    table.dispatchEvent(new CustomEvent('multiRecordSelection:action:delete', {
      bubbles: true,
      cancelable: true,
      detail: {
        identifier: '',
        checkboxes: table.querySelectorAll('input'),
        configuration: { idField: 'uid', tableName: 'tt_content', content: 'Delete all?' },
      },
    }));
    return document.querySelector<ModalElement>('typo3-backend-modal')!.content;
  };

  afterEach((): void => {
    document.querySelector('typo3-backend-modal')?.remove();
    table.remove();
  });

  it('only shows the configured message if no selected record has references or translations', (): void => {
    expect(getModalContent(['data-uid="1"', 'data-uid="2"'])).to.equal('Delete all?');
  });

  it('warns about references to the selected records', (): void => {
    expect(getModalContent(['data-uid="1" data-reference-count="2"', 'data-uid="2"']))
      .to.equal('Delete all?\nclip_deleteMarkedReferences');
  });

  it('warns about translations of the selected records', (): void => {
    expect(getModalContent(['data-uid="1" data-translation-count="1"', 'data-uid="2" data-reference-count="1"']))
      .to.equal('Delete all?\nclip_deleteMarkedReferences\nclip_deleteMarkedTranslations');
  });
});
