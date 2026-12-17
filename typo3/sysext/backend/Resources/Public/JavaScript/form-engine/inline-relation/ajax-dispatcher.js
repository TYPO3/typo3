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
import c from"@typo3/core/ajax/ajax-request.js";import{JavaScriptItemProcessor as a}from"@typo3/core/java-script-item-processor.js";import o from"@typo3/backend/notification.js";import p from"@typo3/backend/utility.js";import{AjaxResponse as f}from"@typo3/core/ajax/ajax-response.js";class l{constructor(e){this.objectGroup=null,this.objectGroup=e}newRequest(e){return new c(e)}getEndpoint(e){if(typeof TYPO3.settings.ajaxUrls[e]<"u")return TYPO3.settings.ajaxUrls[e];throw new Error('Undefined endpoint for route "'+e+'"')}send(e,t){const r=e.post(this.createRequestBody(t)).then(async s=>this.processResponse(await s.resolve()));return r.catch(async s=>{if(!(s instanceof DOMException&&s.name==="AbortError")){if(s instanceof f){const n=await s.resolve().catch(()=>null),i=typeof n=="object"&&n!==null&&typeof n.message=="string";o.error(i&&n.title?n.title:"Error "+s.raw().status,i?n.message:s.raw().statusText);return}o.error("Error "+s.message)}}),r}createRequestBody(e){const t={};for(let r=0;r<e.length;r++)t["ajax["+r+"]"]=e[r];return t["ajax[context]"]=JSON.stringify(this.getContext()),t}getContext(){let e;return typeof TYPO3.settings.FormEngineInline.config[this.objectGroup]<"u"&&typeof TYPO3.settings.FormEngineInline.config[this.objectGroup].context<"u"&&(e=TYPO3.settings.FormEngineInline.config[this.objectGroup].context),e}processResponse(e){if(e.hasErrors)for(const t of e.messages)o.error(t.title,t.message);return e.stylesheetFiles&&document.querySelector("head").append(...e.stylesheetFiles.filter(t=>t).map(t=>{const r=document.createElement("link");return r.rel="stylesheet",r.type="text/css",r.href=t,r})),typeof e.inlineData=="object"&&(TYPO3.settings.FormEngineInline=p.mergeDeep(TYPO3.settings.FormEngineInline,e.inlineData)),e.scriptItems instanceof Array&&e.scriptItems.length>0&&new a().processItems(e.scriptItems),e}}export{l as AjaxDispatcher};
