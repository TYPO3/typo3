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
import '@typo3/adminpanel/modules/preview.js';

describe('TYPO3/CMS/Adminpanel/Modules/PreviewModule', () => {
  let container: HTMLElement;

  const initialize = (timestamp: string): { date: HTMLInputElement, time: HTMLInputElement, target: HTMLInputElement } => {
    container.innerHTML = `
      <input type="checkbox" id="typo3-adminPanel-simulate-date-toggle" checked>
      <div id="typo3-adminPanel-preview_simulateDate">
        <input type="date" id="preview_simulateDate-date-hr" data-bs-target="preview_simulateDate">
        <input type="time" id="preview_simulateDate-time-hr" data-bs-target="preview_simulateDate">
        <input type="hidden" id="preview_simulateDate" value="${timestamp}">
      </div>
    `;
    window.dispatchEvent(new Event('load'));
    return {
      date: container.querySelector('#preview_simulateDate-date-hr')!,
      time: container.querySelector('#preview_simulateDate-time-hr')!,
      target: container.querySelector('#preview_simulateDate')!,
    };
  };

  beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
  });

  afterEach(() => {
    container.remove();
  });

  it('runs in a timezone that differs from UTC', () => {
    expect(new Date(2023, 8, 5).getTimezoneOffset()).to.not.equal(0);
  });

  [
    { season: 'summer', local: new Date(2023, 8, 5, 14, 30), date: '2023-09-05', time: '14:30' },
    { season: 'winter', local: new Date(2023, 0, 5, 14, 30), date: '2023-01-05', time: '14:30' },
    { season: 'summer, shortly after midnight', local: new Date(2023, 8, 5, 0, 30), date: '2023-09-05', time: '00:30' },
    { season: 'night of the change to winter time', local: new Date(2023, 9, 29, 1, 30), date: '2023-10-29', time: '01:30' },
  ].forEach(({ season, local, date, time }) => {
    it(`displays the simulated date in local time (${season})`, () => {
      const fields = initialize((local.valueOf() / 1000).toString());
      expect(fields.date.value).to.equal(date);
      expect(fields.time.value).to.equal(time);
    });

    it(`keeps the simulated date when a field is submitted unchanged (${season})`, () => {
      const timestamp = (local.valueOf() / 1000).toString();
      const fields = initialize(timestamp);
      fields.time.dispatchEvent(new Event('change'));
      expect(fields.target.value).to.equal(timestamp);
    });
  });

  it('leaves the fields empty without a simulated date', () => {
    const fields = initialize('');
    expect(fields.date.value).to.equal('');
    expect(fields.time.value).to.equal('');
  });
});
