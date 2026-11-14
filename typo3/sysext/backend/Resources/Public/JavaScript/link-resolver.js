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
import p from"@typo3/core/ajax/ajax-request.js";const o=new Map,s=new Map;function r(t){return!/^(https?|mailto|tel|ftp|sms):|^[/#?]/i.test(t.trim())}function m(t){const e=t.replace(/^(mailto|tel):/i,""),n=/^mailto:/i.test(t)?"actions-envelope":/^tel:/i.test(t)?"actions-phone":"actions-link";return{type:null,title:e,path:null,url:t,icon:n}}function u(t,e){return e+":"+t}function a(t,e=0){if(t=t.trim(),!r(t))return Promise.resolve(m(t));const n=u(t,e),l=o.get(n);if(l!==void 0)return l;const c=new p(TYPO3.settings.ajaxUrls.link_preview).withQueryArguments(e>0?{href:t,pid:e}:{href:t}).get().then(i=>i.resolve()).then(i=>(s.set(n,i),i)).catch(()=>(o.delete(n),{type:null,title:null,path:null,url:null,icon:"actions-link"}));return o.set(n,c),c}function k(){o.clear(),s.clear()}function w(t,e=0){if(s.get(u(t.trim(),e))?.url===null)return;const n=window.open("","_blank");n!==null&&(n.opener=null,a(t,e).then(l=>{l.url?n.location.href=l.url:n.close()}))}export{k as clearResolvedLinks,r as needsResolving,w as openResolvedLink,a as resolveLink};
