<?php

declare(strict_types=1);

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

namespace TYPO3\CMS\Core\Tests\Functional\Resource\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MetaDataRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filemetadata'];

    #[Test]
    public function canUpdateAnExistingFieldWithEmptyValue(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->update(1, [
            'copyright' => '',
        ]);
        self::assertSame('', $result['copyright']);
    }

    #[Test]
    public function canUpdateAnExistingFieldWithNewValue(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->update(1, [
            'copyright' => 'Something New',
        ]);
        self::assertSame('Something New', $result['copyright']);
    }

    #[Test]
    public function updateCropsValueToMaximumLengthOfField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->update(1, [
            'title' => str_repeat('a', 300),
        ]);
        self::assertSame(str_repeat('a', 255), $result['title']);
        self::assertSame(str_repeat('a', 255), $subject->findByFileUid(1)['title']);
    }

    #[Test]
    public function updateCropsMultibyteValueByCharacters(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->update(1, [
            'title' => str_repeat('联', 300),
        ]);
        self::assertSame(str_repeat('联', 255), $result['title']);
    }

    #[Test]
    public function updateKeepsValueWithinMaximumLengthOfField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->update(1, [
            'title' => str_repeat('联', 255),
        ]);
        self::assertSame(str_repeat('联', 255), $result['title']);
    }

    /**
     * "alternative" is a TEXT column limited to 65535 bytes on MySQL and MariaDB,
     * which is cropped by bytes without splitting a multibyte character.
     * Other platforms have no length limit for TEXT columns and keep the value.
     */
    #[Test]
    public function updateCropsMultibyteValueOfTextFieldWithoutSplittingCharacters(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $value = str_repeat('联', 30000);
        $subject->update(1, [
            'alternative' => $value,
        ]);
        $storedValue = $subject->findByFileUid(1)['alternative'];
        self::assertTrue(mb_check_encoding($storedValue, 'UTF-8'));
        self::assertStringStartsWith($storedValue, $value);
    }

    #[Test]
    public function createMetaDataRecordCropsValueToMaximumLengthOfField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->createMetaDataRecord(2, [
            'title' => str_repeat('a', 300),
        ]);
        self::assertSame(str_repeat('a', 255), $result['title']);
    }

    #[Test]
    public function copyTranslationsCopiesLiveTranslationsToTargetFile(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FilesWithTranslatedMetaData.csv');
        $this->get(MetaDataRepository::class)->copyTranslations(1, 2);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/CopyTranslationsCopiesLiveTranslations.csv');
    }

    #[Test]
    public function copyTranslationsKeepsExistingTranslationsOfTargetFile(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FilesWithTranslatedMetaData.csv');
        $this->get(MetaDataRepository::class)->copyTranslations(1, 3);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/CopyTranslationsKeepsExistingTranslations.csv');
    }

    #[Test]
    public function updateSynchronizesDimensionsToTranslationsAndWorkspaceVersions(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaDataInWorkspace.csv');
        $this->get(MetaDataRepository::class)->update(1, [
            'width' => 640,
            'height' => 427,
        ]);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/UpdateSynchronizesDimensionsToWorkspaceVersions.csv');
    }

    #[Test]
    public function createMetaDataRecordCreatesLocalizedRecord(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FileWithMetaData.csv');
        $subject = $this->get(MetaDataRepository::class);
        $result = $subject->createMetaDataRecord(1, [
            'sys_language_uid' => 1,
            'l10n_parent' => 1,
        ]);
        self::assertSame(1, (int)$result['file']);
        self::assertSame(1, (int)$result['sys_language_uid']);
        self::assertSame(1, (int)$result['l10n_parent']);
        self::assertGreaterThan(0, (int)$result['uid']);
    }

    #[Test]
    public function metaDataRecordCreatedByDataHandlerHasNoContentDates(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_metadata' => ['NEW1' => ['pid' => 0, 'title' => 'New metadata']]], []);
        $dataHandler->process_datamap();
        $record = BackendUtility::getRecord('sys_file_metadata', $dataHandler->substNEWwithIDs['NEW1']);

        self::assertSame(0, $record['content_creation_date']);
        self::assertSame(0, $record['content_modification_date']);
    }
}
