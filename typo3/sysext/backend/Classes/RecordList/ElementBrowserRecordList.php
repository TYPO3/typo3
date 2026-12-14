<?php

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

namespace TYPO3\CMS\Backend\RecordList;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Resource\Filter\FileExtensionFilter;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Displays the page tree for browsing database records.
 */
#[Autoconfigure(public: true, shared: false)]
class ElementBrowserRecordList extends DatabaseRecordList
{
    /**
     * Table name of the field pointing to this element browser
     */
    protected string $relatingTable = '';

    /**
     * Field name of the field pointing to this element browser
     */
    protected string $relatingField = '';

    /**
     * Record type of the record holding the field pointing to this element browser
     */
    protected string $relatingRecordType = '';

    /**
     * Returns the title (based on $code) of a record (from table $table) with the proper link around (that is for "pages"-records a link to the level of that record...)
     */
    public function linkWrapItems(string $table, int $uid, string $code, RecordInterface $record): string
    {
        $row = $record->getRawRecord()->toArray();
        if (!$code) {
            $code = '<i>[' . htmlspecialchars($this->getLanguageService()->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.no_title')) . ']</i>';
        } else {
            $code = BackendUtility::getRecordTitlePrep($code);
        }
        $title = BackendUtility::getRecordTitle($table, $row);

        $ATag = '<a href="#" data-close="0" title="' . htmlspecialchars($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:addToList')) . '">';
        $ATag_alt = '<a href="#" data-close="1" title="' . htmlspecialchars($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:addToList')) . '">';
        $ATag_e = '</a>';
        $out = '<span data-uid="' . htmlspecialchars($row['uid']) . '" data-table="' . htmlspecialchars($table) . '" data-title="' . htmlspecialchars($title) . '">';
        $out .= $ATag . $this->iconFactory->getIcon('actions-plus', IconSize::SMALL)->render() . $ATag_e . $ATag_alt . $code . $ATag_e;
        $out .= '</span>';

        return $out;
    }

    /**
     * Check if all row listing conditions are fulfilled.
     *
     * @param RecordInterface $record Record
     * @return bool True, if all conditions are fulfilled.
     */
    protected function isRowListingConditionFulfilled(RecordInterface $record): bool
    {
        $table = $record->getMainType();
        $returnValue = true;
        if (!$this->relatingField) {
            return true;
        }
        if (!$this->relatingTable) {
            return true;
        }
        $schema = $this->tcaSchemaFactory->get($this->relatingTable);
        if ($this->relatingRecordType !== '' && $schema->hasSubSchema($this->relatingRecordType)) {
            $schema = $schema->getSubSchema($this->relatingRecordType);
        }
        $field = $schema->getField($this->relatingField);
        $tcaFieldConfig = $field->getConfiguration();
        foreach ($tcaFieldConfig['filter'] ?? [] as $filter) {
            if (!$filter['userFunc']) {
                continue;
            }
            $parameters = $filter['parameters'] ?? [];
            $parameters['values'] = [$table . '_' . $record->getUid()];
            $parameters['tcaFieldConfig'] = $tcaFieldConfig;
            $valueArray = GeneralUtility::callUserFunction($filter['userFunc'], $parameters, $this);
            if (empty($valueArray)) {
                $returnValue = false;
            }
        }
        if ($field->isType(TableColumnType::FILE)) {
            /** @var FileExtensionFilter $fileExtensionFilter */
            $fileExtensionFilter = GeneralUtility::makeInstance(FileExtensionFilter::class);
            $valueArray = $fileExtensionFilter->filter(
                [$table . '_' . $record->getUid()],
                (string)($tcaFieldConfig['allowed'] ?? ''),
                (string)($tcaFieldConfig['disallowed'] ?? ''),
            );
            if ($valueArray === []) {
                $returnValue = false;
            }
        }
        return $returnValue;
    }

    /**
     * Set which pointing field (in the TCEForm) we are currently rendering the element browser for
     *
     * @param string $tableName Table name
     * @param string $fieldName Field name
     * @param string $recordType Record type, to respect "columnsOverrides" of the field
     */
    public function setRelatingTableAndField(string $tableName, string $fieldName, string $recordType = ''): void
    {
        // Check validity of the input data
        if ($this->tcaSchemaFactory->has($tableName)) {
            $this->relatingTable = $tableName;
            if ($this->tcaSchemaFactory->get($tableName)->hasField($fieldName)) {
                $this->relatingField = $fieldName;
                $this->relatingRecordType = $recordType;
            }
        }
    }
}
