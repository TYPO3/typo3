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

namespace TYPO3\CMS\Core\Imaging\ImageManipulation;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Schema\Exception\UndefinedFieldException;
use TYPO3\CMS\Core\Schema\Exception\UndefinedSchemaException;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolves the crop configuration of a file reference from the TCA of the
 * field it is attached to, and creates the "crop" value a file reference
 * gets when it is created in the backend.
 *
 * The crop configuration of "sys_file_reference.crop" is merged in the same
 * order as FormEngine does: the field configuration, "overrideChildTca" of
 * the parent field (including "columnsOverrides" of the parent record type)
 * and "columnsOverrides" of the file type.
 */
#[Autoconfigure(public: true)]
final readonly class FileReferenceCropResolver
{
    private const FILE_REFERENCE_TABLE = 'sys_file_reference';
    private const CROP_FIELD = 'crop';

    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private CropVariantsNormalizer $cropVariantsNormalizer,
    ) {}

    /**
     * Creates the initial "crop" value for a reference of the given file in a
     * file field: every crop variant gets the crop area of its configuration,
     * restricted to its selected aspect ratio and centered in the image.
     *
     * Returns an empty string where FormEngine stores no crop value either:
     * for files without dimensions, for file types that do not show the crop
     * field, for file extensions the crop field does not allow, and for a
     * read-only crop field.
     *
     * @param string $table The table of the record the file is attached to, e.g. "tt_content"
     * @param string $fieldName The file field of the record, e.g. "image"
     * @param string|null $recordType The type of the record, e.g. "textpic", to respect its "columnsOverrides"
     * @throws InvalidConfigurationException
     * @throws UndefinedSchemaException if the table has no TCA
     * @throws UndefinedFieldException if the table has no such field
     * @throws \InvalidArgumentException if the field is no file field
     */
    public function createInitialCropValue(File|FileReference $file, string $table, string $fieldName, ?string $recordType = null): string
    {
        if (empty($file->getProperty('width'))) {
            return '';
        }
        $overrideChildTca = $this->resolveOverrideChildTca($table, $fieldName, $recordType);
        $cropFieldConfiguration = $this->resolveCropFieldConfiguration($file, $overrideChildTca);
        if (!$this->isCropFieldShownForFileType((string)$file->getType(), $overrideChildTca)
            || !empty($cropFieldConfiguration['readOnly'])
            || !$this->isAllowedFileExtension($file, $cropFieldConfiguration)
        ) {
            return '';
        }
        $cropVariants = $this->cropVariantsNormalizer->normalize($cropFieldConfiguration['cropVariants'] ?? null);
        return (string)CropVariantCollection::create('', $cropVariants)->applyRatioRestrictionToSelectedCropArea($file);
    }

    /**
     * Returns the crop variants the crop tool offers for a reference of the
     * given file in a file field.
     *
     * @throws InvalidConfigurationException
     * @throws UndefinedSchemaException if the table has no TCA
     * @throws UndefinedFieldException if the table has no such field
     * @throws \InvalidArgumentException if the field is no file field
     */
    public function resolveCropVariants(File|FileReference $file, string $table, string $fieldName, ?string $recordType = null): array
    {
        $overrideChildTca = $this->resolveOverrideChildTca($table, $fieldName, $recordType);
        $cropFieldConfiguration = $this->resolveCropFieldConfiguration($file, $overrideChildTca);
        return $this->cropVariantsNormalizer->normalize($cropFieldConfiguration['cropVariants'] ?? null);
    }

    private function resolveCropFieldConfiguration(File|FileReference $file, array $overrideChildTca): array
    {
        $fileType = (string)$file->getType();
        return array_replace_recursive(
            $this->getFieldConfiguration($this->tcaSchemaFactory->get(self::FILE_REFERENCE_TABLE), $fileType, self::CROP_FIELD),
            $overrideChildTca['columns'][self::CROP_FIELD]['config'] ?? [],
            $overrideChildTca['types'][$fileType]['columnsOverrides'][self::CROP_FIELD]['config'] ?? []
        );
    }

    private function resolveOverrideChildTca(string $table, string $fieldName, ?string $recordType): array
    {
        $schema = $this->tcaSchemaFactory->get($table);
        if (!$schema->getField($fieldName)->isType(TableColumnType::FILE)) {
            throw new \InvalidArgumentException(
                sprintf('Field "%s" of table "%s" is no file field.', $fieldName, $table),
                1796829865
            );
        }
        return $this->getFieldConfiguration($schema, $recordType, $fieldName)['overrideChildTca'] ?? [];
    }

    /**
     * The sub schema of a type contains the field with its "columnsOverrides" applied, but only
     * where the "showitem" of the type lists the field. Elsewhere the field of the schema is used.
     */
    private function getFieldConfiguration(TcaSchema $schema, ?string $type, string $fieldName): array
    {
        if ($type !== null && $schema->hasSubSchema($type) && $schema->getSubSchema($type)->hasField($fieldName)) {
            return $schema->getSubSchema($type)->getField($fieldName)->getConfiguration();
        }
        return $schema->getField($fieldName)->getConfiguration();
    }

    /**
     * FormEngine renders the crop field only where the "showitem" of the file
     * type lists it, directly or in a palette. "overrideChildTca" may replace
     * that "showitem".
     */
    private function isCropFieldShownForFileType(string $fileType, array $overrideChildTca): bool
    {
        $fileReferenceSchema = $this->tcaSchemaFactory->get(self::FILE_REFERENCE_TABLE);
        if (!$fileReferenceSchema->hasSubSchema($fileType)) {
            return false;
        }
        $showItem = $overrideChildTca['types'][$fileType]['showitem']
            ?? $fileReferenceSchema->getSubSchema($fileType)->getRawConfiguration()['showitem']
            ?? '';
        $palettes = $fileReferenceSchema->getRawConfiguration()['palettes'] ?? [];
        foreach (GeneralUtility::trimExplode(',', (string)$showItem, true) as $showItemEntry) {
            [$name, , $paletteName] = GeneralUtility::trimExplode(';', $showItemEntry . ';;;');
            if ($name === self::CROP_FIELD) {
                return true;
            }
            if ($name !== '--palette--' || $paletteName === '') {
                continue;
            }
            foreach (GeneralUtility::trimExplode(',', (string)($palettes[$paletteName]['showitem'] ?? ''), true) as $paletteEntry) {
                if (GeneralUtility::trimExplode(';', $paletteEntry)[0] === self::CROP_FIELD) {
                    return true;
                }
            }
        }
        return false;
    }

    private function isAllowedFileExtension(File|FileReference $file, array $cropFieldConfiguration): bool
    {
        $allowedExtensions = $cropFieldConfiguration['allowedExtensions'] ?? $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'];
        return in_array(
            strtolower($file->getExtension()),
            GeneralUtility::trimExplode(',', strtolower((string)$allowedExtensions), true),
            true
        );
    }
}
