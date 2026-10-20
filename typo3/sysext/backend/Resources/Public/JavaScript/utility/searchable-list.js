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
class r{static{this.threshold=7}static removeLastCharacter(t){const e=Array.from(new Intl.Segmenter().segment(t)).at(-1);return t.slice(0,e?.index??0)}static scrollIntoView(t,e,i){if(e.getClientRects().length===0)return;const u=t.getBoundingClientRect(),o=e.getBoundingClientRect(),s=getComputedStyle(e),n=Math.max(0,parseFloat(s.outlineWidth)+parseFloat(s.outlineOffset)),c=u.top+t.clientTop+t.clientHeight;if(o.top-n<i){t.scrollTop+=Math.floor(o.top-n-i);return}o.bottom+n>c&&(t.scrollTop+=Math.ceil(o.bottom+n-c))}}class a{constructor(t){this.output=t,this.timeout=null}announce(t,e=0){if(this.cancel(),e===0){this.output(t);return}this.timeout=window.setTimeout(()=>{this.timeout=null,this.output(t)},e)}cancel(){this.timeout!==null&&(clearTimeout(this.timeout),this.timeout=null)}}export{a as SearchAnnouncer,r as SearchableList};
