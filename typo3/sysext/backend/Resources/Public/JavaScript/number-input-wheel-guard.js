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
class n{constructor(){this.handleWheel=t=>{const e=t.composedPath()[0];e instanceof HTMLInputElement&&e.type==="number"&&e.matches(":focus")&&e.blur()},document.addEventListener("wheel",this.handleWheel,{passive:!0,capture:!0})}}var u=new n;export{u as default};
