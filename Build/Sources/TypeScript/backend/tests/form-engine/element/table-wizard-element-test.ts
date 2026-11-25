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
import '@typo3/backend/form-engine/element/table-wizard-element.js';
import type { TableWizardElement } from '@typo3/backend/form-engine/element/table-wizard-element.js';
import { expect } from '@open-wc/testing';
import type { } from 'mocha';

describe('@typo3/backend/form-engine/element/table-wizard-element', () => {
  let container: HTMLElement;
  let textarea: HTMLTextAreaElement;

  const createSelect = (name: string, values: string[], selected: string): HTMLSelectElement => {
    const select = document.createElement('select');
    select.name = name;
    values.forEach((value: string): void => {
      const option = document.createElement('option');
      option.value = value;
      option.selected = value === selected;
      select.append(option);
    });
    container.append(select);
    return select;
  };

  const createWizard = async (value: string, delimiter: string, enclosure: string): Promise<TableWizardElement> => {
    textarea.value = value;
    const wizard = document.createElement('typo3-formengine-table-wizard');
    wizard.setAttribute('type', 'input');
    wizard.setAttribute('selector', '#table-wizard-test-textarea');
    wizard.setAttribute('delimiter', delimiter);
    wizard.setAttribute('enclosure', enclosure);
    wizard.setAttribute('delimiter-field', 'data[tt_content][1][table_delimiter]');
    wizard.setAttribute('enclosure-field', 'data[tt_content][1][table_enclosure]');
    container.append(wizard);
    await wizard.updateComplete;
    return wizard;
  };

  const cellValues = (wizard: TableWizardElement): string[][] => Array.from(wizard.querySelectorAll('tbody tr'))
    .map((row: Element): string[] => Array.from(row.querySelectorAll<HTMLInputElement>('input[data-col]'))
      .map((input: HTMLInputElement): string => input.value));

  const changeCell = async (wizard: TableWizardElement, row: number, col: number, value: string): Promise<void> => {
    const input = wizard.querySelector<HTMLInputElement>(`input[data-row="${row}"][data-col="${col}"]`)!;
    input.value = value;
    input.dispatchEvent(new Event('change'));
    await wizard.updateComplete;
  };

  beforeEach((): void => {
    container = document.createElement('div');
    textarea = document.createElement('textarea');
    textarea.id = 'table-wizard-test-textarea';
    container.append(textarea);
    document.body.append(container);
  });

  afterEach((): void => {
    container.remove();
  });

  it('keeps an enclosed value containing the delimiter in one cell', async (): Promise<void> => {
    const wizard = await createWizard('"foo,bar","baz"\n', ',', '"');
    expect(cellValues(wizard)).to.eql([['foo,bar', 'baz']]);
  });

  it('reads a doubled enclosure as a literal enclosure character', async (): Promise<void> => {
    const wizard = await createWizard('"say ""hi""","x"\n', ',', '"');
    expect(cellValues(wizard)).to.eql([['say "hi"', 'x']]);
  });

  it('reads values that are not enclosed although an enclosure is configured', async (): Promise<void> => {
    const wizard = await createWizard('a|"b|c"|d\n', '|', '"');
    expect(cellValues(wizard)).to.eql([['a', 'b|c', 'd']]);
  });

  it('splits on the delimiter only when no enclosure is configured', async (): Promise<void> => {
    const wizard = await createWizard('a|b|c\n', '|', '');
    expect(cellValues(wizard)).to.eql([['a', 'b', 'c']]);
  });

  it('keeps a value containing the delimiter enclosed when writing', async (): Promise<void> => {
    const wizard = await createWizard('', ',', '"');
    await changeCell(wizard, 0, 0, 'foo,bar');
    expect(textarea.value).to.equal('"foo,bar"\n');
  });

  it('doubles the enclosure character inside a value when writing', async (): Promise<void> => {
    const wizard = await createWizard('"a","b"\n', ',', '"');
    await changeCell(wizard, 0, 1, 'say "hi"');
    expect(textarea.value).to.equal('"a","say ""hi"""\n');
  });

  it('writes the table with a delimiter and enclosure changed in the form', async (): Promise<void> => {
    const delimiterSelect = createSelect('data[tt_content][1][table_delimiter]', ['124', '44'], '124');
    const enclosureSelect = createSelect('data[tt_content][1][table_enclosure]', ['0', '34'], '0');
    const wizard = await createWizard('A|B|C\n', '|', '');

    delimiterSelect.value = '44';
    delimiterSelect.dispatchEvent(new Event('change', { bubbles: true }));
    enclosureSelect.value = '34';
    enclosureSelect.dispatchEvent(new Event('change', { bubbles: true }));
    await wizard.updateComplete;

    expect(textarea.value).to.equal('"A","B","C"\n');
    expect(cellValues(wizard)).to.eql([['A', 'B', 'C']]);

    await changeCell(wizard, 0, 0, 'foo,bar');
    expect(textarea.value).to.equal('"foo,bar","B","C"\n');
  });

  it('leaves an empty field untouched when the delimiter changes', async (): Promise<void> => {
    const delimiterSelect = createSelect('data[tt_content][1][table_delimiter]', ['124', '44'], '124');
    await createWizard('', '|', '');

    delimiterSelect.value = '44';
    delimiterSelect.dispatchEvent(new Event('change', { bubbles: true }));

    expect(textarea.value).to.equal('');
  });
});
