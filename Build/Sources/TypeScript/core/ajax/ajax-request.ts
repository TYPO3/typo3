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

import { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import { InputTransformer, type GenericKeyValue } from './input-transformer';
import type { RequestMiddleware, RequestHandler } from '@typo3/core/ajax/ajax-request-types';
import { UrlFactory } from '@typo3/core/factory/url-factory';
import { topDocument } from '@typo3/core/utility/top-window';

/**
 * @example send data as `Content-Type: multipart/form-data` (default)
 * const request = new AjaxRequest('/endpoint');
 * const response = request.post({item: { first: 'value'}});
 * // sends `item[first]=value` in request body (analogous)
 * // can be used like this server-side
 * // `$value = ServerRequest::getParsedBody()['item']['first']`
 *
 * @example send data as `Content-Type: application/json` (must be set explicit)
 * const request = new AjaxRequest('/endpoint');
 * const response = request.post({item: { first: 'value'}});
 * // sends `{"item":{"first":"value"}}` in request body
 * // can be used like this server-side
 * // `$value = json_decode((string)ServerRequest::getBody(), true)['item']['first']`
 */
class AjaxRequest {
  private static readonly defaultOptions: RequestInit = {
    credentials: 'same-origin'
  };

  private readonly url: URL;
  private readonly abortController: AbortController;
  private fetch: RequestHandler;

  constructor(url: URL|string) {
    this.url = url instanceof URL ? url : new URL(url, window.location.origin + window.location.pathname);
    this.abortController = new AbortController();
    this.fetch = (request: Request) => fetch(request);
  }

  /**
   * Clones the AjaxRequest object, generates the final query string and uses it for the request
   *
   * @param {string|array|GenericKeyValue} data
   * @return {AjaxRequest}
   */
  public withQueryArguments(data: string | Array<string> | GenericKeyValue | URLSearchParams): AjaxRequest {
    const clone = this.clone();

    if (Array.isArray(data)) {
      data = new URLSearchParams(data.join('&'));
    } else if (!(data instanceof URLSearchParams)) {
      data = UrlFactory.createSearchParams(data);
    }
    for (const [key, value] of data.entries()) {
      this.url.searchParams.append(key, value);
    }
    return clone;
  }

  /**
   * Executes a regular GET request
   *
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  public async get(init: RequestInit = {}): Promise<AjaxResponse> {
    const localDefaultOptions: RequestInit = {
      method: 'GET',
    };

    const response = await this.send({ ...localDefaultOptions, ...init });
    return new AjaxResponse(response);
  }

  /**
   * Executes a (by default uncached) POST request
   *
   * @param {string | FormData | GenericKeyValue} data
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  public async post(data: string | FormData | GenericKeyValue, init: RequestInit = {}): Promise<AjaxResponse> {
    const localDefaultOptions: RequestInit = {
      body: typeof data === 'string' || data instanceof FormData ? data : ( Object.keys(data).length ? InputTransformer.byHeader(data, init?.headers) : undefined),
      cache: 'no-cache',
      method: 'POST',
    };

    const response = await this.send({ ...localDefaultOptions, ...init });
    return new AjaxResponse(response);
  }

  /**
   * Executes a (by default uncached) PUT request
   *
   * @param {string | FormData | GenericKeyValue} data
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  public async put(data: string | FormData | GenericKeyValue, init: RequestInit = {}): Promise<AjaxResponse> {
    const localDefaultOptions: RequestInit = {
      body: typeof data === 'string' || data instanceof FormData ? data : InputTransformer.byHeader(data, init?.headers),
      cache: 'no-cache',
      method: 'PUT',
    };

    const response = await this.send({ ...localDefaultOptions, ...init });
    return new AjaxResponse(response);
  }

  /**
   * Executes a (by default uncached) PATCH request
   *
   * @param {string | FormData | GenericKeyValue} data
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  public async patch(data: string | FormData | GenericKeyValue, init: RequestInit = {}): Promise<AjaxResponse> {
    const localDefaultOptions: RequestInit = {
      body: typeof data === 'string' || data instanceof FormData ? data : InputTransformer.byHeader(data, init?.headers),
      cache: 'no-cache',
      method: 'PATCH',
    };

    const response = await this.send({ ...localDefaultOptions, ...init });
    return new AjaxResponse(response);
  }

  /**
   * Executes a regular DELETE request
   *
   * @param {string | FormData | GenericKeyValue} data
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  public async delete(data: string | FormData | GenericKeyValue = {}, init: RequestInit = {}): Promise<AjaxResponse> {
    const localDefaultOptions: RequestInit = {
      cache: 'no-cache',
      method: 'DELETE',
    };

    if ((typeof data === 'string' && data.length > 0) || data instanceof FormData) {
      localDefaultOptions.body = data;
    } else if (typeof data === 'object' && Object.keys(data).length > 0) {
      localDefaultOptions.body = InputTransformer.byHeader(data, init?.headers);
    }

    const response = await this.send({ ...localDefaultOptions, ...init });
    return new AjaxResponse(response);
  }

  /**
   * Aborts the current request by using the AbortController
   */
  public abort(): void {
    this.abortController.abort();
  }

  /**
   * Adds an outer middleware around the fetch invocation.
   * Previous registered middlewares are handled after
   * the one(s) that is/are added here.
   *
   * @param {RequestMiddleware | RequestMiddleware[]} middleware
   * @return {AjaxRequest}
   */
  public addMiddleware(middleware: RequestMiddleware | RequestMiddleware[]): AjaxRequest {
    if (Array.isArray(middleware)) {
      middleware.forEach(middleware => this.addMiddleware(middleware));
      return this;
    }

    const next = this.fetch;
    this.fetch = (request: Request) => middleware(request, next);
    return this;
  }

  /**
   * Clones the current AjaxRequest object
   *
   * @return {AjaxRequest}
   */
  private clone(): AjaxRequest {
    return Object.assign(Object.create(this), this);
  }

  /**
   * Sends the requests by using the fetch API
   *
   * @param {RequestInit} init
   * @return {Promise<Response>}
   */
  private async send(init: RequestInit = {}): Promise<Response> {
    const response = await this.fetch(new Request(this.url, this.getMergedOptions(init)));
    if (response.status === 401) {
      topDocument.dispatchEvent(new CustomEvent('typo3:ajax-request:unauthorized'));
    }
    if (!response.ok) {
      throw new AjaxResponse(response);
    }
    return response;
  }

  /**
   * Merge the incoming RequestInit object with the pre-defined default options
   *
   * @param {RequestInit} init
   * @return {RequestInit}
   */
  private getMergedOptions(init: RequestInit): RequestInit {
    const { signal, ...initOptions } = init;
    signal?.addEventListener('abort', () => this.abortController.abort());
    return { ...AjaxRequest.defaultOptions, ...initOptions, signal: this.abortController.signal };
  }
}

export default AjaxRequest;
