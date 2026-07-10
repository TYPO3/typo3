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
import s from"@typo3/core/event/regular-event.js";import r from"@typo3/backend/form-engine.js";import u from"@typo3/backend/form-engine-validation.js";class n extends HTMLElement{constructor(){super(...arguments),this.initialized=!1}get value(){return n.parse(this.latInput.value,this.lngInput.value)}get scale(){return Number(this.getAttribute("scale")??6)}static parse(t,e){if(t.trim()===""||e.trim()==="")return null;const i={lat:parseFloat(t),lng:parseFloat(e)};return Number.isFinite(i.lat)&&Number.isFinite(i.lng)?i:null}setValue(t){this.latInput.value=t===null?"":t.lat.toFixed(this.scale),this.lngInput.value=t===null?"":t.lng.toFixed(this.scale),this.update(),this.validate()}connectedCallback(){if(this.initialized)return;const t=this.querySelector(".t3js-coordinate-lat"),e=this.querySelector(".t3js-coordinate-lng"),i=this.querySelector(".t3js-coordinate-value");if(!(t===null||e===null||i===null)){this.latInput=t,this.lngInput=e,this.hiddenInput=i,this.initialized=!0;for(const l of[this.latInput,this.lngInput])new s("input",()=>this.update()).bindTo(l),new s("change",()=>{const a=parseFloat(l.value);Number.isFinite(a)&&(l.value=a.toFixed(this.scale),this.update()),this.validate()}).bindTo(l)}}validate(){u.validateField(this.latInput),u.validateField(this.lngInput)}update(){this.latInput.required=this.lngInput.required=this.latInput.value===""!=(this.lngInput.value==="");const t=this.value,e=t===null?"":JSON.stringify(t);e!==this.hiddenInput.value&&(this.hiddenInput.value=e,r.markFieldAsChanged(this.hiddenInput))}}window.customElements.define("typo3-formengine-element-coordinate",n);export{n as CoordinateElement,n as default};
