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
import Modal, { type ModalElement } from '@typo3/backend/modal.js';
import { SeverityEnum } from '@typo3/backend/enum/severity.js';
import { expect } from '@open-wc/testing';
import { createSandbox } from 'sinon';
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

  describe('severity', () => {
    const sandbox = createSandbox();

    afterEach(() => {
      sandbox.restore();
    });

    const requestDeletion = (configuration: { severity?: SeverityEnum }): { severity?: SeverityEnum, buttonClass?: string } => {
      const advanced = sandbox.stub(Modal, 'advanced');
      const row = document.createElement('div');
      row.dataset.multiRecordSelectionElement = 'true';
      row.dataset.uid = '1';
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      row.append(checkbox);
      document.dispatchEvent(new CustomEvent('multiRecordSelection:action:delete', {
        detail: {
          identifier: '',
          checkboxes: [checkbox],
          configuration: { idField: 'uid', tableName: 'tt_content', ...configuration },
        },
      }));
      const options = advanced.firstCall.args[0];
      return { severity: options.severity, buttonClass: options.buttons![1].btnClass };
    };

    it('uses the configured severity', () => {
      expect(requestDeletion({ severity: SeverityEnum.error })).to.deep.equal({ severity: SeverityEnum.error, buttonClass: 'btn-danger' });
    });

    it('falls back to the warning severity', () => {
      expect(requestDeletion({})).to.deep.equal({ severity: SeverityEnum.warning, buttonClass: 'btn-warning' });
    });
  });
});
