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
import l from"@typo3/core/utility/text-normalizer.js";class h{constructor(){this.ranges=new Set}static{this.highlightName="typo3-search-result"}static normalize(t){return l.foldCaseAndDiacritics(l.normalizeInvisibleCharacters(t))}static getHighlight(){if(!("highlights"in CSS))return null;let t=CSS.highlights.get(h.highlightName);return t===void 0&&(t=new Highlight,CSS.highlights.set(h.highlightName,t)),t}clear(){const t=h.getHighlight();this.ranges.forEach(n=>t?.delete(n)),this.ranges.clear()}highlight(t,n){const i=h.getHighlight();if(i===null||n==="")return;const a=this.getTextPositions(t);for(const e of this.findMatches(a.map(o=>o.node.data).join(""),n)){const o=a.find(d=>e.start<d.end),r=a.findLast(d=>e.end>d.start),s=document.createRange();s.setStart(o.node,e.start-o.start),s.setEnd(r.node,e.end-r.start),i.add(s),this.ranges.add(s)}}getTextPositions(t){const n=[];let i=0;const a=document.createTreeWalker(t,NodeFilter.SHOW_TEXT,{acceptNode:e=>e.parentElement.closest('[aria-hidden="true"], .icon, script, style')?NodeFilter.FILTER_REJECT:NodeFilter.FILTER_ACCEPT});for(;a.nextNode();){const e=a.currentNode;n.push({node:e,start:i,end:i+e.length}),i+=e.length}return n}findMatches(t,n){const i=[];for(const{segment:r,index:s}of new Intl.Segmenter().segment(t))for(let d=0;d<h.normalize(r).length;d++)i.push({start:s,end:s+r.length});const a=h.normalize(t),e=[];let o=a.indexOf(n);for(;o!==-1;){const r={start:i[o].start,end:i[o+n.length-1].end},s=e.at(-1);s!==void 0&&s.end>r.start?s.end=r.end:e.push(r),o=a.indexOf(n,o+n.length)}return e}}export{h as SearchResultHighlighter};
