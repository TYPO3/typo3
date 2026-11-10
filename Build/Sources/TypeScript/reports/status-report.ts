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

import DocumentService from '@typo3/core/document-service';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import { JavaScriptItemProcessor, type JavaScriptItem } from '@typo3/core/java-script-item-processor';

interface StatusProviderResponse {
  html: string;
  javaScriptItems: JavaScriptItem[];
}

/**
 * Loads the statuses of the status provider groups, each by one AJAX request, a limited number at the same time.
 */
export class StatusReport {
  constructor(private readonly concurrency: number = 4) {
  }

  public async load(wrappers: HTMLElement[]): Promise<void> {
    const queue = [...wrappers];
    const worker = async (): Promise<void> => {
      let wrapper: HTMLElement | undefined;
      while ((wrapper = queue.shift()) !== undefined) {
        await this.loadGroup(wrapper);
      }
    };
    await Promise.all(Array.from({ length: this.concurrency }, worker));
  }

  private async loadGroup(wrapper: HTMLElement): Promise<void> {
    const queryArguments: Record<string, string> = { group: wrapper.dataset.statusProviderGroup ?? '' };
    if (wrapper.dataset.statusProviderAdminCmd) {
      queryArguments.adminCmd = wrapper.dataset.statusProviderAdminCmd;
    }
    let data: StatusProviderResponse;
    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.reports_status_provider)
        .withQueryArguments(queryArguments)
        .get();
      data = await response.resolve();
    } catch {
      this.renderError(wrapper);
      return;
    }
    wrapper.innerHTML = data.html;
    wrapper.removeAttribute('aria-busy');
    if (Array.isArray(data.javaScriptItems) && data.javaScriptItems.length > 0) {
      try {
        await new JavaScriptItemProcessor().processItems(data.javaScriptItems);
      } catch (error) {
        console.error(error);
      }
    }
    wrapper.dispatchEvent(new CustomEvent('typo3:reports:status-provider-loaded', {
      bubbles: true,
      detail: { group: wrapper.dataset.statusProviderGroup },
    }));
  }

  private renderError(wrapper: HTMLElement): void {
    const callout = document.createElement('div');
    callout.classList.add('callout', 'callout-danger');
    const content = document.createElement('div');
    content.classList.add('callout-content');
    const title = document.createElement('div');
    title.classList.add('callout-title');
    title.textContent = wrapper.dataset.statusProviderError ?? '';
    content.append(title);
    callout.append(content);
    wrapper.replaceChildren(callout);
    wrapper.removeAttribute('aria-busy');
  }
}

DocumentService.ready().then((): void => {
  new StatusReport().load(Array.from(document.querySelectorAll<HTMLElement>('[data-status-provider-group]')));
});
