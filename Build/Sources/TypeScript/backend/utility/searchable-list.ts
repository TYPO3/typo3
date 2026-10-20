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

/**
 * This class holds the behaviour that dropdown menus and searchable selects
 * share for their search: the threshold, editing the search term, scrolling
 * the list and announcing results.
 *
 * @internal
 */
export class SearchableList {
  /**
   * Lists with this number of entries or more show the search field when they open.
   */
  public static readonly threshold = 7;

  /**
   * Removes the last character as the user sees it, including combining
   * accents and characters that take more than one UTF-16 code unit.
   */
  public static removeLastCharacter(value: string): string {
    const last = Array.from(new Intl.Segmenter().segment(value)).at(-1);
    return value.slice(0, last?.index ?? 0);
  }

  /**
   * Scrolls the list so that the entry and its focus outline are fully visible
   * between the top edge and the bottom of the list.
   */
  public static scrollIntoView(list: HTMLElement, entry: HTMLElement, top: number): void {
    if (entry.getClientRects().length === 0) {
      return;
    }
    const bounds = list.getBoundingClientRect();
    const rect = entry.getBoundingClientRect();
    const style = getComputedStyle(entry);
    const outline = Math.max(0, parseFloat(style.outlineWidth) + parseFloat(style.outlineOffset));
    const bottom = bounds.top + list.clientTop + list.clientHeight;
    if (rect.top - outline < top) {
      list.scrollTop += Math.floor(rect.top - outline - top);
      return;
    }
    if (rect.bottom + outline > bottom) {
      list.scrollTop += Math.ceil(rect.bottom + outline - bottom);
    }
  }
}

/**
 * This class sends messages to a live region. A delayed message replaces
 * the pending one, so fast typing announces only the last result.
 *
 * @internal
 */
export class SearchAnnouncer {
  private timeout: number | null = null;

  public constructor(private readonly output: (message: string) => void) {
  }

  public announce(message: string, delay = 0): void {
    this.cancel();
    if (delay === 0) {
      this.output(message);
      return;
    }
    this.timeout = window.setTimeout(() => {
      this.timeout = null;
      this.output(message);
    }, delay);
  }

  public cancel(): void {
    if (this.timeout === null) {
      return;
    }
    clearTimeout(this.timeout);
    this.timeout = null;
  }
}
