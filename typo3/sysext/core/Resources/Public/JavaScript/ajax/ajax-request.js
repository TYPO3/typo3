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
import{AjaxResponse as o}from"@typo3/core/ajax/ajax-response.js";import{InputTransformer as r}from"@typo3/core/ajax/input-transformer.js";class i{static{this.defaultOptions={credentials:"same-origin"}}constructor(e){this.url=e instanceof URL?e:new URL(e,window.location.origin+window.location.pathname),this.abortController=new AbortController,this.fetch=t=>fetch(t)}withQueryArguments(e){const t=this.clone();e instanceof URLSearchParams||(e=new URLSearchParams(r.toSearchParams(e)));for(const[n,s]of e.entries())this.url.searchParams.append(n,s);return t}async get(e={}){const t={method:"GET"},n=await this.send({...t,...e});return new o(n)}async post(e,t={}){const n={body:typeof e=="string"||e instanceof FormData?e:Object.keys(e).length?r.byHeader(e,t?.headers):void 0,cache:"no-cache",method:"POST"},s=await this.send({...n,...t});return new o(s)}async put(e,t={}){const n={body:typeof e=="string"||e instanceof FormData?e:r.byHeader(e,t?.headers),cache:"no-cache",method:"PUT"},s=await this.send({...n,...t});return new o(s)}async delete(e={},t={}){const n={cache:"no-cache",method:"DELETE"};typeof e=="string"&&e.length>0||e instanceof FormData?n.body=e:typeof e=="object"&&Object.keys(e).length>0&&(n.body=r.byHeader(e,t?.headers));const s=await this.send({...n,...t});return new o(s)}abort(){this.abortController.abort()}addMiddleware(e){if(Array.isArray(e))return e.forEach(n=>this.addMiddleware(n)),this;const t=this.fetch;return this.fetch=n=>e(n,t),this}clone(){return Object.assign(Object.create(this),this)}async send(e={}){const t=await this.fetch(new Request(this.url,this.getMergedOptions(e)));if(!t.ok)throw new o(t);return t}getMergedOptions(e){const{signal:t,...n}=e;return t?.addEventListener("abort",()=>this.abortController.abort()),{...i.defaultOptions,...n,signal:this.abortController.signal}}}export{i as default};
