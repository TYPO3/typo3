import { test, expect } from '../../fixtures/setup-fixtures';
import * as path from 'node:path';
import * as fs from 'node:fs';
import * as os from 'node:os';

test.describe('File Operations', () => {
  test.beforeEach(async ({ backend }) => {
    await backend.gotoModule('media_management');
  });

  test('File CRUD operations', async ({ backend, page }) => {
    const fileName = 'typo3-test-' + Date.now() + '.txt';
    const codeMirrorSelector = 'typo3-t3editor-codemirror[name="data[editfile][0][data]"]';
    const fileContent = 'Some Text';

    await test.step('Create a file with content', async () => {
      // Click "New File" button
      const newFileButton = backend.contentFrame.locator('.module-docheader .btn[title="New File"]');
      await backend.modal.open(newFileButton);

      // Get modal iframe
      const modalFrame = page.frameLocator('typo3-backend-modal iframe[name="modal_frame"]');

      // Verify dialog title
      await expect(modalFrame.getByRole('heading', { name: 'Create new textfile' })).toBeVisible();

      const fileNameInput = modalFrame.locator('input[name="data[newfile][0][data]"]');
      await fileNameInput.fill(fileName);
      await modalFrame.getByRole('button', { name: 'Create file' }).click();

      // await expect(modalFrame.locator(flashMessageSelector)).toContainText('File created:');

      // Wait for CodeMirror to be visible
      const codeMirror = modalFrame.locator(codeMirrorSelector);
      await expect(codeMirror).toBeVisible();

      await expect(modalFrame.locator('.cm-activeLineGutter').first()).toBeVisible();

      // Set content using CodeMirror API
      await codeMirror.locator('.cm-activeLine').fill(fileContent);

      await expect(codeMirror.locator('.cm-activeLine')).toContainText(fileContent);
    });

    await test.step('Save the file', async () => {
      const modalFrame = page.frameLocator('typo3-backend-modal iframe[name="modal_frame"]');

      // Click save button
      const saveButton = modalFrame.locator('.module-docheader button[name="_savedok"]');
      await saveButton.click();

      // Wait for CodeMirror to be visible again after save
      await expect(modalFrame.locator(codeMirrorSelector)).toBeVisible();

      // Verify content is preserved
      await modalFrame.locator(codeMirrorSelector).evaluate((editor: any) => {
        const content = editor.getContent();
        if (content !== 'Some Text') {
          throw new Error(`Expected content 'Some Text' but got '${content}'`);
        }
      });
    });

    await test.step('Close the file and return to list view', async () => {
      const modalFrame = page.frameLocator('typo3-backend-modal iframe[name="modal_frame"]');

      // Click close button
      const closeButton = modalFrame.locator('.module-docheader .btn[title="Close"]');
      await closeButton.click();

      // Close the modal by clicking the close button in the dialog
      const modal = page.locator('typo3-backend-modal > dialog');
      await expect(modal).toBeVisible();
      await page.locator('typo3-backend-modal .t3js-modal-close').click();
      await expect(modal).not.toBeVisible();

      // Verify file appears in list
      await expect(backend.contentFrame.locator('[data-multi-record-selection-element="true"]').getByText(fileName).first()).toBeVisible();
    });

    await test.step('Delete the file', async () => {
      // Right click on the file
      const fileRow = backend.contentFrame.locator(`[data-filelist-identifier="1:/${fileName}"] [data-filelist-action="primary"]`);
      await fileRow.click({ button: 'right' });

      // Click delete from context menu
      await page.locator('button[data-contextmenu-id="root_delete"]').click();

      // Confirm deletion in modal
      const modal = page.locator('typo3-backend-modal > dialog');
      await expect(modal).toBeVisible();
      await backend.modal.click({ text: 'Yes, delete this file' });

      // Wait for file to be removed from list
      await expect(backend.contentFrame.locator(`[data-filelist-identifier="1:/${fileName}"]`)).not.toBeVisible();

      // Verify file is no longer in the list
      await expect(backend.contentFrame.locator('[data-multi-record-selection-element="true"]').getByRole('button').getByText(fileName)).not.toBeVisible();
    });
  });

  test('Deleting a folder refreshes the file storage tree', async ({ backend, page }) => {
    const documentRoot = process.env.PLAYWRIGHT_DOCUMENT_ROOT
      || path.join(__dirname, '../../../../../typo3temp/var/tests/playwright-composer/public');
    const parentFolderName = 'playwright-delete-parent-' + Date.now();
    const childFolderName = 'playwright-delete-child';
    const parentFolderPath = path.join(documentRoot, 'fileadmin', 'styleguide', parentFolderName);
    fs.mkdirSync(path.join(parentFolderPath, childFolderName), { recursive: true });

    try {
      await backend.fileTree.refresh();
      const parentFolder = await backend.fileTree.open('fileadmin', 'styleguide', parentFolderName);
      await backend.waitForModuleResponse();

      // Expand the parent folder, so the nested folder is visible in the tree
      await parentFolder.locator('.node-toggle').click();
      await backend.fileTree.isReady();
      await expect(backend.fileTree.tree.getByText(childFolderName)).toBeVisible();

      const childFolderTile = backend.contentFrame.locator('[data-multi-record-selection-element="true"]', { hasText: childFolderName });
      await expect(childFolderTile).toBeVisible();
      await childFolderTile.hover();
      await childFolderTile.locator('input[type="checkbox"]').check();

      await backend.contentFrame.locator('[data-multi-record-selection-action="delete"]').click();
      const treeRefresh = page.waitForRequest(request => request.url().includes('/filestorage/tree/fetchData'));
      await backend.modal.click({ text: 'Delete' });
      await treeRefresh;
      await backend.fileTree.isReady();

      await expect(backend.fileTree.tree.getByText(childFolderName)).not.toBeVisible();
      // The parent folder has no subfolders anymore, so the toggle must be gone
      await expect(parentFolder.locator('.node-toggle')).not.toBeAttached();
    } finally {
      fs.rmSync(parentFolderPath, { recursive: true, force: true });
    }
  });

  test('Dragging a folder onto another folder in the file storage tree offers to move it', async ({ backend, page }) => {
    const documentRoot = process.env.PLAYWRIGHT_DOCUMENT_ROOT
      || path.join(__dirname, '../../../../../typo3temp/var/tests/playwright-composer/public');
    const suffix = Date.now();
    const sourceFolderName = 'playwright-drag-source-' + suffix;
    const targetFolderName = 'playwright-drag-target-' + suffix;
    const parentFolderPath = path.join(documentRoot, 'fileadmin', 'styleguide');
    fs.mkdirSync(path.join(parentFolderPath, sourceFolderName), { recursive: true });
    fs.mkdirSync(path.join(parentFolderPath, targetFolderName), { recursive: true });

    try {
      await backend.fileTree.refresh();
      // The file list handles the drop, so it has to be loaded before dragging
      const fileListLoaded = await backend.moduleLoaded('media_management');
      const sourceFolder = await backend.fileTree.open('fileadmin', 'styleguide', sourceFolderName);
      await fileListLoaded();
      const targetFolder = backend.fileTree.tree.locator('[aria-level="3"]', { hasText: targetFolderName });

      const sourceBox = (await sourceFolder.boundingBox())!;
      const targetBox = (await targetFolder.boundingBox())!;
      await page.mouse.move(sourceBox.x + 60, sourceBox.y + sourceBox.height / 2);
      await page.mouse.down();
      await page.mouse.move(sourceBox.x + 70, sourceBox.y + sourceBox.height / 2, { steps: 5 });
      // Firefox on Linux hands the pointer over to the native drag session,
      // which makes the tree receive a mouseout without a related target
      await sourceFolder.dispatchEvent('mouseout', { bubbles: true, relatedTarget: null });
      await page.mouse.move(targetBox.x + 60, targetBox.y + targetBox.height / 2, { steps: 10 });
      await page.mouse.up();

      const modal = page.locator('typo3-backend-modal > dialog');
      await expect(modal).toBeVisible();
      await expect(modal.getByRole('button', { name: 'Move' })).toBeVisible();
      await page.locator('typo3-backend-modal .t3js-modal-close').click();
      await expect(modal).not.toBeVisible();
    } finally {
      fs.rmSync(path.join(parentFolderPath, sourceFolderName), { recursive: true, force: true });
      fs.rmSync(path.join(parentFolderPath, targetFolderName), { recursive: true, force: true });
    }
  });

  test('Deleting a file does not refresh the file storage tree', async ({ backend, page }) => {
    const documentRoot = process.env.PLAYWRIGHT_DOCUMENT_ROOT
      || path.join(__dirname, '../../../../../typo3temp/var/tests/playwright-composer/public');
    const fileName = 'playwright-delete-file-' + Date.now() + '.txt';
    const filePath = path.join(documentRoot, 'fileadmin', 'styleguide', fileName);
    fs.writeFileSync(filePath, 'Delete me');

    try {
      await backend.fileTree.refresh();
      await backend.fileTree.open('fileadmin', 'styleguide');
      await backend.waitForModuleResponse();

      const fileTile = backend.contentFrame.locator('[data-multi-record-selection-element="true"]', { hasText: fileName });
      await expect(fileTile).toBeVisible();
      await fileTile.hover();
      await fileTile.locator('input[type="checkbox"]').check();

      const treeRequests: Array<string> = [];
      page.on('request', (request): void => {
        if (request.url().includes('/filestorage/tree/fetchData')) {
          treeRequests.push(request.url());
        }
      });

      await backend.contentFrame.locator('[data-multi-record-selection-action="delete"]').click();
      await backend.modal.click({ text: 'Delete' });
      await expect(fileTile).not.toBeVisible();

      expect(treeRequests).toEqual([]);
    } finally {
      fs.rmSync(filePath, { force: true });
    }
  });

  test('Creating a folder after deleting a folder does not resubmit the delete request', async ({ backend, page }) => {
    const documentRoot = process.env.PLAYWRIGHT_DOCUMENT_ROOT
      || path.join(__dirname, '../../../../../typo3temp/var/tests/playwright-composer/public');
    const parentFolderName = 'playwright-resubmit-parent-' + Date.now();
    const childFolderName = 'playwright-resubmit-child';
    const newFolderName = 'playwright-resubmit-created';
    const parentFolderPath = path.join(documentRoot, 'fileadmin', 'styleguide', parentFolderName);
    fs.mkdirSync(path.join(parentFolderPath, childFolderName), { recursive: true });

    try {
      await backend.fileTree.refresh();
      await backend.fileTree.open('fileadmin', 'styleguide', parentFolderName);
      await backend.waitForModuleResponse();

      const childFolderTile = backend.contentFrame.locator('[data-multi-record-selection-element="true"]', { hasText: childFolderName });
      await expect(childFolderTile).toBeVisible();
      await childFolderTile.hover();
      await childFolderTile.locator('input[type="checkbox"]').check();

      // The delete command is sent as form POST. Answering it with a redirect keeps
      // the list a GET document, so reloading it does not repeat the deletion.
      const deleteResponse = page.waitForResponse(response =>
        response.request().method() === 'POST' && response.url().includes('/typo3/module/file/list')
      );
      await backend.contentFrame.locator('[data-multi-record-selection-action="delete"]').click();
      await backend.modal.click({ text: 'Delete' });
      expect((await deleteResponse).status()).toBe(303);
      await expect(childFolderTile).not.toBeVisible();

      // Create a folder in the overlay and close it again
      await backend.modal.open(backend.contentFrame.locator('.module-docheader .btn[title="New Folder"]'));
      const modalFrame = page.frameLocator('typo3-backend-modal iframe[name="modal_frame"]');
      await modalFrame.locator('input[name="data[newfolder][0][data]"]').fill(newFolderName);
      await modalFrame.getByRole('button', { name: 'Create folder' }).click();
      await expect(modalFrame.locator('.element-browser-body')).toContainText(newFolderName);
      await page.locator('typo3-backend-modal button.t3js-modal-close').click();

      await expect(backend.contentFrame.locator('[data-multi-record-selection-element="true"]', { hasText: newFolderName })).toBeVisible();
    } finally {
      fs.rmSync(parentFolderPath, { recursive: true, force: true });
    }
  });

  test('Upload file', async ({ backend, page }) => {
    // Prepare file for upload with a timestamp attached to it. The test only
    // verifies that the upload flow works, not the file's content, so create
    // an empty placeholder rather than shipping a fixture binary.
    const randomUploadFileName = 'blue_mountains' + Date.now() + '.jpg';
    const randomUploadFile = path.join(os.tmpdir(), randomUploadFileName);
    fs.writeFileSync(randomUploadFile, '');

    const alertContainer = '#alert-container';

    await test.step('Upload file', async () => {
      // Set file input and upload file
      const fileInput = backend.contentFrame.locator('input.upload-file-picker');
      await fileInput.setInputFiles(randomUploadFile);

      // Wait for upload progress to disappear
      await expect(backend.contentFrame.locator('.upload-queue-item .upload-queue-progress')).not.toBeVisible({ timeout: 30000 });
    });

    await test.step('Verify upload notification', async () => {
      // Wait for filename in alert container
      const alert = page.locator(alertContainer);
      await expect(alert.getByText(randomUploadFileName)).toBeVisible({ timeout: 12000 });

      // Close alert
      await alert.locator('[role="alertdialog"]', { hasText: 'uploaded to' }).locator('.close').click();

      // Wait for reload notification
      await expect(alert.getByText('Reload filelist')).toBeVisible({ timeout: 15000 });

      // Dismiss reload notification
      await alert.locator('a[title="Dismiss"]').click();
    });

    await test.step('Verify file in upload queue and list', async () => {
      // Verify file appears in upload queue
      await expect(backend.contentFrame.locator('.upload-queue-item').getByText(randomUploadFileName)).toBeVisible();

      // Reload the file list
      await backend.contentFrame.locator('a[title="Reload"]').click();
      await backend.waitForModuleResponse();

      // Verify file appears in the file list
      await expect(backend.contentFrame.locator('[data-multi-record-selection-element="true"]').getByText(randomUploadFileName).first()).toBeVisible();
    });
  });

  test('Upload file by pasting it from the clipboard', async ({ backend, page }) => {
    const pastedFileName = 'pasted' + Date.now() + '.txt';

    await backend.contentFrame.locator('body').evaluate((body: HTMLElement, fileName: string) => {
      const clipboardData = new DataTransfer();
      clipboardData.items.add(new File(['pasted content'], fileName, { type: 'text/plain' }));
      body.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
    }, pastedFileName);

    await expect(backend.contentFrame.locator('.upload-queue-item').getByText(pastedFileName)).toBeVisible();
    await expect(page.locator('#alert-container').getByText(pastedFileName)).toBeVisible({ timeout: 12000 });
  });

  test('Pasting a file into a form field does not upload it', async ({ backend, page }) => {
    const pasteFile = (selector: string, fileName: string) => backend.contentFrame.locator(selector).evaluate((element: HTMLElement, fileName: string) => {
      const clipboardData = new DataTransfer();
      clipboardData.items.add(new File(['pasted content'], fileName, { type: 'text/plain' }));
      element.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
    }, fileName);
    const fieldFileName = 'pasted-into-field' + Date.now() + '.txt';
    const pageFileName = 'pasted-into-page' + Date.now() + '.txt';

    await pasteFile('input[name="searchTerm"]', fieldFileName);
    // Paste into the page afterwards: once that upload has finished, one of the field would be queued as well
    await pasteFile('body', pageFileName);

    await expect(page.locator('#alert-container').getByText(pageFileName)).toBeVisible({ timeout: 12000 });
    await expect(backend.contentFrame.locator('.upload-queue-item').getByText(fieldFileName)).toHaveCount(0);
  });
});
