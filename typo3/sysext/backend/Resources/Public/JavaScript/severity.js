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
import{SeverityEnum as e}from"@typo3/backend/enum/severity.js";import{topWindow as n,openerTopWindow as o}from"@typo3/core/utility/top-window.js";class a{static{this.notice=e.notice}static{this.info=e.info}static{this.ok=e.ok}static{this.warning=e.warning}static{this.error=e.error}static getCssClass(i){let t;switch(i){case e.notice:t="notice";break;case e.ok:t="success";break;case e.warning:t="warning";break;case e.error:t="danger";break;case e.info:default:t="info"}return t}static fromValue(i,t=e.warning){const s=Number.parseInt(i??"",10);return Object.values(e).includes(s)?s:t}}let r=n.TYPO3?.Severity??o()?.TYPO3?.Severity;r||(r=a,typeof TYPO3<"u"&&(TYPO3.Severity=r));export{a as default};
