import { clearResolvedLinks, needsResolving, resolveLink } from '@typo3/backend/link-resolver.js';
import { expect } from '@open-wc/testing';
import { stub, type SinonStub } from 'sinon';
import type { } from 'mocha';

describe('@typo3/backend/link-resolver', () => {
  describe('needsResolving', () => {
    for (const href of ['t3://page?uid=3', 't3://file?uid=12', 't3://record?identifier=news&uid=1', '17', 'fileadmin/foo.pdf']) {
      it(`asks the backend to resolve "${href}"`, () => {
        expect(needsResolving(href)).to.equal(true);
      });
    }
    for (const href of ['https://typo3.org/', 'mailto:info@example.com', 'tel:+4912345', '/relative', '#anchor']) {
      it(`does not resolve "${href}"`, () => {
        expect(needsResolving(href)).to.equal(false);
      });
    }
  });

  describe('resolveLink', () => {
    it('describes external links without a backend request', async () => {
      const resolved = await resolveLink('https://typo3.org/');
      expect(resolved.title).to.equal('https://typo3.org/');
      expect(resolved.url).to.equal('https://typo3.org/');
    });
    it('strips the scheme of mail links for the title', async () => {
      const resolved = await resolveLink('mailto:info@example.com');
      expect(resolved.title).to.equal('info@example.com');
      expect(resolved.url).to.equal('mailto:info@example.com');
      expect(resolved.icon).to.equal('actions-envelope');
    });
  });

  describe('resolveLink with a backend request', () => {
    let fetchStub: SinonStub<Parameters<typeof fetch>, Promise<Response>>;

    function requestedQuery(call: number): Record<string, string> {
      const request = fetchStub.getCall(call).args[0] as Request;
      return Object.fromEntries(new URL(request.url).searchParams);
    }

    beforeEach((): void => {
      window.TYPO3 = window.TYPO3 || {} as typeof window.TYPO3;
      window.TYPO3.settings = { ajaxUrls: { link_preview: '/link/preview' } } as unknown as typeof window.TYPO3.settings;
      fetchStub = stub(window, 'fetch');
      fetchStub.callsFake(async (): Promise<Response> => new Response(
        JSON.stringify({ type: 'record', title: 'Developers', path: '/', url: null, icon: 'actions-link' }),
        { headers: { 'Content-Type': 'application/json' } },
      ));
    });

    afterEach((): void => {
      fetchStub.restore();
      clearResolvedLinks();
    });

    it('sends the page id the link is edited on', async () => {
      const resolved = await resolveLink('t3://record?identifier=category&uid=1', 42);
      expect(requestedQuery(0)).to.deep.equal({ href: 't3://record?identifier=category&uid=1', pid: '42' });
      expect(resolved.title).to.equal('Developers');
    });

    it('omits the page id without page context', async () => {
      await resolveLink('t3://record?identifier=category&uid=1');
      expect(requestedQuery(0)).to.deep.equal({ href: 't3://record?identifier=category&uid=1' });
    });

    it('caches results per page', async () => {
      await resolveLink('t3://record?identifier=category&uid=1', 42);
      await resolveLink('t3://record?identifier=category&uid=1', 42);
      await resolveLink('t3://record?identifier=category&uid=1', 7);
      expect(fetchStub.callCount).to.equal(2);
    });
  });
});
