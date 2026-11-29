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
import{AjaxResponse as i}from"@typo3/core/ajax/ajax-response.js";import c from"@typo3/core/ajax/ajax-request.js";import{SeverityEnum as l}from"@typo3/backend/enum/severity.js";import"@typo3/backend/element/progress-bar-element.js";import n from"@typo3/backend/notification.js";import p from"@typo3/backend/modal.js";import{html as d}from"lit";import a from"~labels/workspaces.messages";class m{constructor(){this.ajaxRoute="workspace_dispatch",this.progressBar=null}renderSendToStageWindow(r){const e=r[0].result,o=p.advanced({title:a.get("actionSendToStage"),content:d`<div class=modal-loading><typo3-backend-spinner size=large></typo3-backend-spinner></div>`,severity:l.info,buttons:[{text:a.get("cancel"),active:!0,btnClass:"btn-default",name:"cancel",trigger:()=>{o.hideModal()}},{text:a.get("ok"),btnClass:"btn-primary",name:"ok"}],callback:t=>{const s=t.ownerDocument.createElement("typo3-workspaces-send-to-stage-form");s.data=e,t.querySelector(".t3js-modal-body")?.replaceChildren(s)}});return o}sendRemoteRequest(r,e="#workspace-content-wrapper"){this.progressBar=document.createElement("typo3-backend-progress-bar"),document.querySelector(e)?.prepend(this.progressBar),this.progressBar.start();const o={"Content-Type":"application/json; charset=utf-8"};return new c(TYPO3.settings.ajaxUrls[this.ajaxRoute]).post(r,{headers:o}).catch(async t=>{throw await this.notifyRequestFailure(t),t}).finally(()=>{this.progressBar&&this.progressBar.done()})}generateRemotePayloadBody(r,e){return e instanceof Array||(e=[e]),{data:e,method:r}}notifyActionErrors(r){r?.error&&n.error(a.get("error.dispatch.title"),r.error)}async notifyRequestFailure(r){const e=a.get("error.dispatch.title");if(!(r instanceof i)){n.error(e,a.get("error.dispatch.unavailable"));return}let o;try{o=await r.resolve("json")}catch{n.error(e,a.get("error.dispatch.unavailable"));return}const t=[];if(Array.isArray(o))for(const s of o)s?.error?.message&&t.push(s.error.message);if(t.length===0){n.error(e,a.get("error.dispatch.unknown"));return}t.forEach(s=>n.error(e,s))}}export{m as default};
