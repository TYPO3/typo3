import { expect, test } from '../../fixtures/setup-fixtures';
import { ElementsBasicInputTestData } from '../../fixtures/form-engine';
import { openElementsBasicEditor } from '../../helper/form-engine-elements';

test.beforeEach(async ({ backend }) => {
  await openElementsBasicEditor(backend, 'password');
});

// @todo add other password field variants
const passwordCases: ElementsBasicInputTestData[] = [
  {
    label: 'password_2',
    inputValue: 'Kasper',
    expectedValue: 'Kasper',
    expectedInternalValue: 'Kasper',
    expectedInternalValueAfterSave: '*********',
    // even if `password_2` is not hashed, it never should expose the value
    expectedValueAfterSave: '*********',
  },
];

for (const data of passwordCases) {
  test(`elements_basic password input field: ${data.label}`, async ({ backend }) => {
    await backend.formEngine.runInputFieldTest(data);
  });
}

const generatorCases = [
  { label: 'password_4', title: 'Create random hex string' },
  { label: 'password_5', title: 'Create random base64 string' },
];

for (const data of generatorCases) {
  test(`elements_basic password generator keeps the generated value: ${data.label}`, async ({ backend }) => {
    const section = backend.formEngine.elementsBasicFormSection(data.label);
    const visible = section.locator('input[data-formengine-input-name]').first();
    const inputName = await visible.getAttribute('data-formengine-input-name');
    const hidden = section.locator(`input[name="${inputName}"]`);

    await section.getByTitle(data.title).click();

    await expect(visible).not.toHaveValue('');
    const generatedPassword = await visible.inputValue();
    await expect(hidden).toHaveValue(generatedPassword);
  });
}
