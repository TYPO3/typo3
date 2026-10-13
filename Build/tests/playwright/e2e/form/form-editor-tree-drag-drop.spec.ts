import { test, expect } from '../../fixtures/setup-fixtures';
import type { Locator, Page } from '@playwright/test';

// The form definition with uid 1 is provided by BackendEnvironment.csv
const formEditorUrl = 'module/form/editor?formPersistenceIdentifier=1';

function treeNode(page: Page, path: string): Locator {
  return page.locator(`typo3-backend-navigation-component-formeditor-tree [data-id="stageAccessibility/${path}"]`);
}

async function toggle(node: Locator, expanded: boolean): Promise<void> {
  if (await node.getAttribute('aria-expanded') !== String(expanded)) {
    await node.locator('.node-toggle').click();
  }
  await expect(node).toHaveAttribute('aria-expanded', String(expanded));
}

async function siblingsOnLevel(page: Page, level: number): Promise<string[]> {
  return page.locator(`typo3-backend-navigation-component-formeditor-tree [role="treeitem"][aria-level="${level}"]`).evaluateAll(
    (elements) => elements
      .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)
      .map((element) => (element.getAttribute('data-id') ?? '').replace('stageAccessibility/', ''))
  );
}

/**
 * Drops on the bottom edge of the 32px high target, in the 20px wide indentation column of the given level
 */
async function dropAfter(source: Locator, target: Locator, level: number): Promise<void> {
  await source.dragTo(target, { targetPosition: { x: 12 + (level - 1) * 20 + 10, y: 30 } });
}

test.describe('form editor tree drag and drop', () => {
  let pageErrors: string[];

  test.beforeEach(async ({ page }) => {
    pageErrors = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await page.goto(formEditorUrl);
    await toggle(treeNode(page, 'page-1'), true);
  });

  test('moves the last element of a fieldset after the fieldset', async ({ page }) => {
    await toggle(treeNode(page, 'page-1/fieldset-1'), true);

    const element = treeNode(page, 'page-1/fieldset-1/text-2');
    await dropAfter(element, element, 3);

    await expect.poll(() => siblingsOnLevel(page, 3)).toEqual(['page-1/text-1', 'page-1/fieldset-1', 'page-1/text-2']);
    expect(pageErrors).toEqual([]);
  });

  test('moves an element after a collapsed fieldset', async ({ page }) => {
    await toggle(treeNode(page, 'page-1/fieldset-1'), false);

    await dropAfter(treeNode(page, 'page-1/text-1'), treeNode(page, 'page-1/fieldset-1'), 3);

    await expect.poll(() => siblingsOnLevel(page, 3)).toEqual(['page-1/fieldset-1', 'page-1/text-1']);
    await toggle(treeNode(page, 'page-1/fieldset-1'), true);
    await expect.poll(() => siblingsOnLevel(page, 4)).toEqual(['page-1/fieldset-1/text-2']);
    expect(pageErrors).toEqual([]);
  });

  test('moves an element after the last element of a fieldset', async ({ page }) => {
    await toggle(treeNode(page, 'page-1/fieldset-1'), true);

    await dropAfter(treeNode(page, 'page-1/text-1'), treeNode(page, 'page-1/fieldset-1/text-2'), 4);

    await expect.poll(() => siblingsOnLevel(page, 4)).toEqual(['page-1/fieldset-1/text-2', 'page-1/fieldset-1/text-1']);
    expect(pageErrors).toEqual([]);
  });

  test('moves a page after a collapsed page', async ({ page }) => {
    await toggle(treeNode(page, 'page-2'), false);

    await dropAfter(treeNode(page, 'page-1'), treeNode(page, 'page-2'), 2);

    await expect.poll(() => siblingsOnLevel(page, 2)).toEqual(['page-2', 'page-1']);
    await toggle(treeNode(page, 'page-2'), true);
    await expect.poll(() => siblingsOnLevel(page, 3)).toContain('page-2/checkbox-1');
    expect(pageErrors).toEqual([]);
  });
});
