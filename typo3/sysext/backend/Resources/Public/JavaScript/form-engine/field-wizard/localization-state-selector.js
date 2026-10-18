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
import o from"@typo3/core/document-service.js";import c from"@typo3/core/event/regular-event.js";var r;(function(i){i.CUSTOM="custom"})(r||(r={}));class u{constructor(t){o.ready().then(()=>{this.registerEventHandler(t)})}registerEventHandler(t){new c("change",a=>{const n=a.target;if(n.closest(".t3js-l10n-state-container")?.parentElement?.matches("typo3-formengine-container-inline"))return;const e=n.closest(".t3js-formengine-field-item")?.querySelector("[data-formengine-input-name]");if(!e)return;const s=e.dataset.lastL10nState||!1,l=n.value;s&&l===s||(l===r.CUSTOM?(s&&(n.dataset.originalLanguageValue=e.value),e.disabled=!1):(s===r.CUSTOM&&(n.closest(".t3js-l10n-state-container").querySelector(".t3js-l10n-state-custom").dataset.originalLanguageValue=e.value),e.disabled=!0),e.value=n.dataset.originalLanguageValue,this.synchronizeDateTimePicker(e),e.dispatchEvent(new Event("change")),e.dataset.lastL10nState=n.value)}).delegateTo(document,'.t3js-l10n-state-container input[type="radio"][name="'+t+'"]')}synchronizeDateTimePicker(t){const a=t._flatpickr;a!==void 0&&(a.altInput instanceof HTMLInputElement&&(a.altInput.disabled=t.disabled),t.value===""?a.clear(!1):a.setDate(t.value,!1))}}export{u as default};
