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
import o from"@typo3/core/document-service.js";import n from"@typo3/core/ajax/ajax-request.js";import{JavaScriptItemProcessor as i}from"@typo3/core/java-script-item-processor.js";class s{constructor(t=4){this.concurrency=t}async load(t){const a=[...t],e=async()=>{let r;for(;(r=a.shift())!==void 0;)await this.loadGroup(r)};await Promise.all(Array.from({length:this.concurrency},e))}async loadGroup(t){const a={group:t.dataset.statusProviderGroup??""};t.dataset.statusProviderAdminCmd&&(a.adminCmd=t.dataset.statusProviderAdminCmd);let e;try{e=await(await new n(TYPO3.settings.ajaxUrls.reports_status_provider).withQueryArguments(a).get()).resolve()}catch{this.renderError(t);return}if(t.innerHTML=e.html,t.removeAttribute("aria-busy"),Array.isArray(e.javaScriptItems)&&e.javaScriptItems.length>0)try{await new i().processItems(e.javaScriptItems)}catch(r){console.error(r)}t.dispatchEvent(new CustomEvent("typo3:reports:status-provider-loaded",{bubbles:!0,detail:{group:t.dataset.statusProviderGroup}}))}renderError(t){const a=document.createElement("div");a.classList.add("callout","callout-danger");const e=document.createElement("div");e.classList.add("callout-content");const r=document.createElement("div");r.classList.add("callout-title"),r.textContent=t.dataset.statusProviderError??"",e.append(r),a.append(e),t.replaceChildren(a),t.removeAttribute("aria-busy")}}o.ready().then(()=>{new s().load(Array.from(document.querySelectorAll("[data-status-provider-group]")))});export{s as StatusReport};
