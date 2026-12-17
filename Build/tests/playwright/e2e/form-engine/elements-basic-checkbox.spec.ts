import { test, expect } from '../../fixtures/setup-fixtures';
import { openElementsBasicEditor } from '../../helper/form-engine-elements';

test.beforeEach(async ({ backend }) => {
  await openElementsBasicEditor(backend, 'check');
});

test('checkbox_4 stores the bitmask of its items', async ({ backend, page }) => {
  const pageErrors: Error[] = [];
  page.on('pageerror', (error: Error) => pageErrors.push(error));

  const formSection = backend.formEngine.elementsBasicFormSection('checkbox_4');
  const valueField = formSection.locator('input[type="hidden"][name$="[checkbox_4]"]');
  const thirdItem = formSection.locator('input[type="checkbox"]').nth(2);
  const thirdItemLabel = formSection.locator('label.form-check-label').nth(2);

  const initialValue = Number(await valueField.inputValue());
  const initiallyChecked = await thirdItem.isChecked();
  const toggledValue = String(initialValue ^ 4);

  await thirdItemLabel.click();
  await expect(thirdItem).toBeChecked({ checked: !initiallyChecked });
  await expect(valueField).toHaveValue(toggledValue);

  await backend.formEngine.save();
  await expect(thirdItem).toBeChecked({ checked: !initiallyChecked });
  await expect(valueField).toHaveValue(toggledValue);

  await thirdItemLabel.click();
  await expect(valueField).toHaveValue(String(initialValue));
  await backend.formEngine.save();

  expect(pageErrors).toEqual([]);
});

test('checkbox_17 switch is highlighted as changed', async ({ backend }) => {
  const formSection = backend.formEngine.elementsBasicFormSection('checkbox_17');
  const check = formSection.locator('.form-check');

  await expect(check).not.toHaveClass(/has-change/);
  await formSection.locator('label.form-check-label').first().click();
  await expect(check).toHaveClass(/has-change/);
});
