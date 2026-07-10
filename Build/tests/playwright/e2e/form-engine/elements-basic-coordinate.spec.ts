import { test, expect } from '../../fixtures/setup-fixtures';
import { openElementsBasicEditor } from '../../helper/form-engine-elements';
import { coordinateField, expectCoordinate } from '../../helper/coordinate-field';

test.beforeEach(async ({ backend }) => {
  await openElementsBasicEditor(backend, 'coordinate');
});

test('typed coordinates are synced to the stored value, rounded to the scale and saved', async ({ backend }) => {
  const field = coordinateField(backend, 'coordinate_1');

  await field.lat.fill('46.5');
  await field.lng.fill('');
  await expect(field.value).toHaveValue('');

  await field.lng.fill('11.12345678');
  await field.lng.blur();
  await expectCoordinate(field, '46.500000', '11.123457');

  await backend.formEngine.save();
  await expectCoordinate(coordinateField(backend, 'coordinate_1'), '46.500000', '11.123457');
});

test('a coordinate with only one of both values blocks saving', async ({ backend }) => {
  const field = coordinateField(backend, 'coordinate_1');

  await field.lat.fill('46.5');
  await field.lng.fill('');
  await field.lng.blur();
  await expect(field.lng).toHaveClass(/has-error/);

  await field.lat.fill('');
  await field.lat.blur();
  await expect(field.lng).not.toHaveClass(/has-error/);
  await expect(field.lat).not.toHaveClass(/has-error/);
});
