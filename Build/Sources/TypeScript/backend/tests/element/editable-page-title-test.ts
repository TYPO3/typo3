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
import '@typo3/backend/element/editable-page-title.js';
import type { EditablePageTitle } from '@typo3/backend/element/editable-page-title.js';
import { expect, fixture, html } from '@open-wc/testing';
import type { } from 'mocha';

describe('@typo3/backend/element/editable-page-title', () => {
  const getHeadings = (element: EditablePageTitle): string[] => Array.from(element.shadowRoot!.querySelectorAll('h1, h2, h3, h4, h5, h6'))
    .map((heading: Element): string => heading.tagName + ' ' + heading.textContent);

  it('renders the page title as first level heading by default', async (): Promise<void> => {
    const element = await fixture<EditablePageTitle>(html`<typo3-backend-editable-page-title pageTitle="Home"></typo3-backend-editable-page-title>`);

    expect(getHeadings(element)).to.deep.equal(['H1 Home']);
  });

  it('renders the page title with the configured heading level', async (): Promise<void> => {
    const element = await fixture<EditablePageTitle>(html`<typo3-backend-editable-page-title pageTitle="Home" heading-level="2"></typo3-backend-editable-page-title>`);

    expect(getHeadings(element)).to.deep.equal(['H2 Home']);
  });

  it('renders the editable page title with the configured heading level', async (): Promise<void> => {
    const element = await fixture<EditablePageTitle>(html`<typo3-backend-editable-page-title pageTitle="Home" pageId="1" editable heading-level="2"></typo3-backend-editable-page-title>`);

    expect(getHeadings(element)).to.deep.equal(['H2 Home']);
  });

  it('falls back to a first level heading for an invalid heading level', async (): Promise<void> => {
    const element = await fixture<EditablePageTitle>(html`<typo3-backend-editable-page-title pageTitle="Home" heading-level="7"></typo3-backend-editable-page-title>`);

    expect(getHeadings(element)).to.deep.equal(['H1 Home']);
  });
});
