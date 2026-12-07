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

namespace TYPO3\CMS\Backend\Form;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolves "columnsOnly" of a record form: the fields to render per table, given as
 * an array or as a comma-separated list.
 *
 * "columnsOnly" comes from the request. PHP turns a numeric table name into an
 * integer key, and a field list can contain values that are not strings.
 *
 * @internal This class is not part of the TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
final readonly class ColumnsOnlyResolver
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Returns the fields per table. A "__hiddenGeneratorFields" key in the request is
     * dropped, because addSlugSourceFields() computes it.
     *
     * @return array<array-key, list<string>>
     */
    public function resolve(mixed $columnsOnly): array
    {
        if (!is_array($columnsOnly)) {
            return [];
        }
        $fieldsPerTable = [];
        foreach ($columnsOnly as $table => $fields) {
            if ($table === '__hiddenGeneratorFields') {
                continue;
            }
            $fieldsPerTable[$table] = $this->toFieldList($fields);
        }
        return $fieldsPerTable;
    }

    /**
     * Adds the source fields of each listed slug field under "__hiddenGeneratorFields",
     * per table. A source field that is listed already is not added again.
     *
     * @param array<array-key, mixed> $columnsOnly
     * @param array<array-key, int|string> $tables The tables of the records in the form
     * @return array<array-key, mixed>
     */
    public function addSlugSourceFields(array $columnsOnly, array $tables): array
    {
        foreach ($tables as $table) {
            $table = (string)$table;
            $fields = $columnsOnly[$table] ?? [];
            if (!is_array($fields) || $fields === [] || !$this->tcaSchemaFactory->has($table)) {
                continue;
            }
            $schema = $this->tcaSchemaFactory->get($table);
            $hiddenFields = [];
            foreach ($fields as $fieldName) {
                if (!is_string($fieldName) || !$schema->hasField($fieldName)) {
                    continue;
                }
                $field = $schema->getField($fieldName);
                $generatorOptions = $field->getConfiguration()['generatorOptions'] ?? [];
                if (!$field->isType(TableColumnType::SLUG) || !is_array($generatorOptions)) {
                    continue;
                }
                $postModifiers = $generatorOptions['postModifiers'] ?? [];
                if (is_array($postModifiers) && $postModifiers !== []) {
                    continue;
                }
                $fieldGroups = $generatorOptions['fields'] ?? [];
                foreach (is_array($fieldGroups) ? $fieldGroups : [$fieldGroups] as $fieldGroup) {
                    $hiddenFields = array_merge($hiddenFields, $this->toFieldList($fieldGroup));
                }
            }
            $hiddenFields = array_values(array_diff(array_unique($hiddenFields), $fields));
            if ($hiddenFields !== []) {
                $columnsOnly['__hiddenGeneratorFields'][$table] = $hiddenFields;
            }
        }
        return $columnsOnly;
    }

    /**
     * @return list<string>
     */
    private function toFieldList(mixed $fields): array
    {
        if (is_string($fields)) {
            return GeneralUtility::trimExplode(',', $fields, true);
        }
        if (!is_array($fields)) {
            return [];
        }
        $fieldList = [];
        foreach ($fields as $field) {
            if (is_string($field) && trim($field) !== '') {
                $fieldList[] = trim($field);
            }
        }
        return $fieldList;
    }
}
