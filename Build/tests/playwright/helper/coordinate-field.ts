import { expect } from '@playwright/test';
import type { Locator } from '@playwright/test';
import type { BackendPage } from '../fixtures/backend-page';

/**
 * Locators of a type=coordinate field in an opened record.
 */
export function coordinateField(backend: BackendPage, fieldName: string) {
  const element = backend.contentFrame.locator(`typo3-formengine-element-coordinate[data-field-name$="[${fieldName}]"]`);
  return {
    element,
    lat: element.locator('.t3js-coordinate-lat'),
    lng: element.locator('.t3js-coordinate-lng'),
    value: element.locator('.t3js-coordinate-value'),
  };
}

export async function expectCoordinate(field: { lat: Locator, lng: Locator, value: Locator }, lat: string, lng: string): Promise<void> {
  await expect(field.lat).toHaveValue(lat);
  await expect(field.lng).toHaveValue(lng);
  await expect(field.value).toHaveValue(JSON.stringify({ lat: parseFloat(lat), lng: parseFloat(lng) }));
}
