import { test } from '../../fixtures/setup-fixtures';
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
