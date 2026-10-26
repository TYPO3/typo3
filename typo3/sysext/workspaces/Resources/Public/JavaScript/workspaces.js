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
import s from"@typo3/core/ajax/ajax-request.js";import{SeverityEnum as i}from"@typo3/backend/enum/severity.js";import n from"nprogress";import c from"@typo3/backend/notification.js";import l from"@typo3/backend/modal.js";import{html as d}from"lit";class m{constructor(){this.ajaxRoute="workspace_dispatch"}renderSendToStageWindow(t){const e=t[0].result,r=l.advanced({title:TYPO3.lang.actionSendToStage,content:d`<div class=modal-loading><typo3-backend-spinner size=large></typo3-backend-spinner></div>`,severity:i.info,buttons:[{text:TYPO3.lang.cancel,active:!0,btnClass:"btn-default",name:"cancel",trigger:()=>{r.hideModal()}},{text:TYPO3.lang.ok,btnClass:"btn-primary",name:"ok"}],callback:o=>{const a=o.ownerDocument.createElement("typo3-workspaces-send-to-stage-form");a.data=e,a.TYPO3lang=TYPO3.lang,o.querySelector(".t3js-modal-body").replaceChildren(a)}});return r}sendRemoteRequest(t,e="#workspace-content-wrapper"){return n.configure({parent:e,showSpinner:!1}),n.start(),new s(TYPO3.settings.ajaxUrls[this.ajaxRoute]).post(t,{headers:{"Content-Type":"application/json; charset=utf-8"}}).then(async r=>(await this.notifyRejectedActions(r),r)).finally(()=>n.done())}generateRemotePayload(t,e={}){return this.generateRemotePayloadBody("RemoteServer",t,e)}generateRemoteMassActionsPayload(t,e={}){return this.generateRemotePayloadBody("MassActions",t,e)}generateRemoteActionsPayload(t,e={}){return this.generateRemotePayloadBody("Actions",t,e)}async notifyRejectedActions(t){let e;try{e=await t.resolve("json")}catch{return}if(Array.isArray(e))for(const r of e){const o=r?.result;o?.success===!1&&typeof o.error=="string"&&o.error!==""&&c.error(TYPO3.lang["error.dispatch.title"],o.error)}}generateRemotePayloadBody(t,e,r){return r instanceof Array||(r=[r]),{action:t,data:r,method:e}}}export{m as default};
