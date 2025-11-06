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
import s from"@typo3/backend/modal.js";import r from"@typo3/core/event/regular-event.js";import n from"@typo3/core/document-service.js";import{SeverityEnum as i}from"@typo3/backend/enum/severity.js";import a from"@typo3/backend/severity.js";import c from"~labels/core.action";import m from"~labels/core.common";class l{constructor(){n.ready().then(()=>this.registerEvents())}registerEvents(){new r("click",this.triggerConfirmation).delegateTo(document,".t3js-confirm-trigger");const e=document.querySelector(".t3js-impexp-toggledisabled");e!==null&&new r("click",this.toggleDisabled).bindTo(e)}triggerConfirmation(){const e=this.dataset.severity==="error"?i.error:i.warning,t=s.confirm(this.dataset.title??"",this.dataset.message??"",e,[{text:c.get("cancel"),active:!0,btnClass:"btn-default",name:"cancel"},{text:this.dataset.buttonOkText||m.get("ok"),btnClass:"btn-"+a.getCssClass(e),name:"ok"}]);t.addEventListener("confirm.button.ok",()=>{const o=document.getElementById("t3js-submit-field");o.name=this.name,o.closest("form")?.submit(),t.hideModal()}),t.addEventListener("confirm.button.cancel",()=>{t.hideModal()})}toggleDisabled(){const e=document.querySelectorAll('table.t3js-impexp-preview tr[data-active="hidden"] input.t3js-exclude-checkbox');if(e.length>0){const t=e.item(0);e.forEach(o=>{o.checked=!t.checked})}}}var d=new l;export{d as default};
