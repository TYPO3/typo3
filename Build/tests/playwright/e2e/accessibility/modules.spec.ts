import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { javaScriptItemsProcessed } from '../../fixtures/module-loaded';

test.describe('modules', () => {
  const dataprovider = {
    'mod_page': {
      'label': 'the page module',
      'route': 'module/web/layout?id=204',
    },
    'mod_records': {
      'label': 'the records module',
      'route': 'module/content/records?id=204',
    },
    'mod_info': {
      'label': 'the status module',
      'route': 'module/content/status',
    },
    'mod_site_configuration': {
      'label': 'the sites module',
      'route': 'module/site/configuration',
    },
    'mod_reports': {
      'label': 'the reports module',
      'route': 'module/system/reports?action=detail&report=status',
    },
    'mod_indexed_search': {
      'label': 'the index engine statistics module',
      'route': 'module/manage/search-index?id=1',
    },
    'mod_recycler': {
      'label': 'the recycler module',
      'route': 'module/web/recycler',
    },
  };
  const defaultDisableRules = ['color-contrast'];
  for (const [key, data] of Object.entries(dataprovider)) {
    test(key + ':' + data.label, async ({ page }) => {
      const url = `${data.route}`;
      await page.goto(url);
      await expect(page).toHaveURL(url);
      const moduleFrame = '#typo3-contentIframe';
      await expect(page.frameLocator(moduleFrame).locator('.module-body')).toBeVisible();
      await javaScriptItemsProcessed(page);
      const disableRules = data.disableRules ? defaultDisableRules.concat(data.disableRules) : defaultDisableRules;
      const accessibilityScanResults = await new AxeBuilder({ page })
        .include(moduleFrame)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .disableRules(disableRules)
        .analyze();
      expect(accessibilityScanResults.violations).toEqual([]);
    });
  }
});
