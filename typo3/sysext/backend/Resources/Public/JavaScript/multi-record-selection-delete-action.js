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
import u from"@typo3/core/event/regular-event.js";import{MultiRecordSelectionAction as f}from"@typo3/backend/multi-record-selection-action.js";import{MultiRecordSelectionSelectors as g}from"@typo3/backend/multi-record-selection.js";import p from"@typo3/backend/modal.js";import{SeverityEnum as b}from"@typo3/backend/enum/severity.js";import h from"@typo3/backend/severity.js";import w from"@typo3/backend/ajax-data-handler.js";import y from"@typo3/backend/notification.js";import S from"~labels/core.common";import s from"~labels/core.mod_web_list";class R{constructor(){new u("multiRecordSelection:action:delete",this.delete.bind(this)).bindTo(document)}delete(r){r.preventDefault();const o=r.detail,i=f.getEntityIdentifiers(o);if(!i.length)return;const e=o.configuration,n=e.tableName||"";if(n==="")return;const t=e.returnUrl||"",c=e.severity??b.warning;p.advanced({title:e.title||"Delete",content:[e.content||"Are you sure you want to delete those records?",...this.getWarnings(o)].join(`
`),severity:c,buttons:[{text:e.cancel||S.get("cancel"),active:!0,btnClass:"btn-default",name:"cancel",trigger:(d,l)=>l.hideModal()},{text:e.ok||s.get("button.delete"),btnClass:"btn-"+h.getCssClass(c),name:"delete",trigger:async(d,l)=>{l.hideModal();try{const a=await w.process({cmd:{[n]:Object.fromEntries(i.map(m=>[m,{delete:1}]))}});if(a.hasErrors)throw new Error("Records could not be deleted",{cause:a.messages});t!==""?r.target.ownerDocument.location.href=t:r.target.ownerDocument.location.reload()}catch{y.error("Could not delete records")}}}]})}getWarnings(r){const o=Array.from(r.checkboxes,t=>t.closest(g.elementSelector)),i=o.filter(t=>Number(t?.dataset.referenceCount)>0).length,e=o.filter(t=>Number(t?.dataset.translationCount)>0).length,n=[];return i>0&&n.push(s.get("clip_deleteMarkedReferences",[String(i)])),e>0&&n.push(s.get("clip_deleteMarkedTranslations",[String(e)])),n}}var C=new R;export{C as default};
