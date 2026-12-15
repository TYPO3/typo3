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
import d from"@typo3/backend/severity.js";import u from"@typo3/core/event/regular-event.js";import p from"@typo3/core/document-service.js";import b from"@typo3/backend/modal.js";import a from"~labels/backend.alt_doc";import{topWindow as l}from"@typo3/core/utility/top-window.js";class y{constructor(){p.ready().then(()=>{new u("click",(r,e)=>{r.preventDefault();let t=e.dataset.redirectUrl;t=encodeURIComponent(t||l.list_frame.document.location.pathname+l.list_frame.document.location.search);const c=e.dataset.filelistDeleteIdentifier,m=e.dataset.filelistDeleteType,i=e.dataset.filelistDeleteUrl+"&data[delete][0][data]="+encodeURIComponent(c??"")+"&data[delete][0][redirect]="+t;if(e.dataset.filelistDeleteCheck){const n=d.fromValue(e.dataset.severity),o=b.confirm(e.dataset.title??"",e.dataset.content??"",n,[{text:a.get("buttons.confirm.delete_file.no"),active:!0,btnClass:"btn-default",name:"no"},{text:m==="delete_folder"?a.get("buttons.confirm.delete_folder.yes"):a.get("buttons.confirm.delete_file.yes"),btnClass:"btn-"+d.getCssClass(n),name:"yes"}]);o.addEventListener("button.clicked",f=>{const s=f.target.name;s==="no"?o.hideModal():s==="yes"&&(o.hideModal(),l.list_frame.location.href=i)})}else l.list_frame.location.href=i}).delegateTo(document,'[data-filelist-delete="true"]')})}}var D=new y;export{D as default};
