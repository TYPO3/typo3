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

import TextNormalizer from '@typo3/core/utility/text-normalizer';

interface TextPosition {
  node: Text;
  start: number;
  end: number;
}

interface Match {
  start: number;
  end: number;
}

/**
 * This class highlights search matches with the CSS Custom Highlight API.
 * It does not change the DOM, so the highlighted markup stays as it is.
 *
 * @internal
 */
export class SearchResultHighlighter {
  public static readonly highlightName = 'typo3-search-result';

  private readonly ranges = new Set<Range>();

  public static normalize(value: string): string {
    return TextNormalizer.foldCaseAndDiacritics(TextNormalizer.normalizeInvisibleCharacters(value));
  }

  private static getHighlight(): Highlight | null {
    if (!('highlights' in CSS)) {
      return null;
    }
    let highlight = CSS.highlights.get(SearchResultHighlighter.highlightName);
    if (highlight === undefined) {
      highlight = new Highlight();
      CSS.highlights.set(SearchResultHighlighter.highlightName, highlight);
    }
    return highlight;
  }

  public clear(): void {
    const highlight = SearchResultHighlighter.getHighlight();
    this.ranges.forEach(range => highlight?.delete(range));
    this.ranges.clear();
  }

  public highlight(entry: HTMLElement, query: string): void {
    const highlight = SearchResultHighlighter.getHighlight();
    if (highlight === null || query === '') {
      return;
    }
    const nodes = this.getTextPositions(entry);
    for (const match of this.findMatches(nodes.map(position => position.node.data).join(''), query)) {
      const start = nodes.find(position => match.start < position.end)!;
      const end = nodes.findLast(position => match.end > position.start)!;
      const range = document.createRange();
      range.setStart(start.node, match.start - start.start);
      range.setEnd(end.node, match.end - end.start);
      highlight.add(range);
      this.ranges.add(range);
    }
  }

  private getTextPositions(entry: HTMLElement): TextPosition[] {
    const positions: TextPosition[] = [];
    let length = 0;
    const walker = document.createTreeWalker(entry, NodeFilter.SHOW_TEXT, {
      acceptNode: (node): number => node.parentElement!.closest('[aria-hidden="true"], .icon, script, style')
        ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT,
    });
    while (walker.nextNode()) {
      const node = walker.currentNode as Text;
      positions.push({ node, start: length, end: length + node.length });
      length += node.length;
    }
    return positions;
  }

  /**
   * Maps normalized matches back to complete original graphemes, including
   * combining accents and characters taking more than one UTF-16 code unit.
   */
  private findMatches(text: string, query: string): Match[] {
    const positions: Match[] = [];
    for (const { segment, index } of new Intl.Segmenter().segment(text)) {
      for (let offset = 0; offset < SearchResultHighlighter.normalize(segment).length; offset++) {
        positions.push({ start: index, end: index + segment.length });
      }
    }
    const normalized = SearchResultHighlighter.normalize(text);
    const matches: Match[] = [];
    let index = normalized.indexOf(query);
    while (index !== -1) {
      const match = { start: positions[index].start, end: positions[index + query.length - 1].end };
      const previous = matches.at(-1);
      if (previous !== undefined && previous.end > match.start) {
        previous.end = match.end;
      } else {
        matches.push(match);
      }
      index = normalized.indexOf(query, index + query.length);
    }
    return matches;
  }
}
