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

namespace TYPO3\CMS\Backend\Record;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Renders human-readable values of records for the backend.
 *
 * The title of a record is based on the label configuration of its schema:
 * "label_userFunc", "label", "label_alt" and "label_alt_force", taking the
 * configuration of the record type of the record into account.
 *
 * The record is expected to contain the values in database format. Field
 * values are formatted by BackendUtility::getProcessedValue(), which e.g.
 * crops long texts. The returned title is not escaped, and is an empty
 * string if no title could be resolved.
 *
 * The schema is determined by the table of the record. A custom schema can
 * be given for records of tables that are not part of the global TCA, e.g.
 * of the site configuration. Relations to other records are however resolved
 * based on the global TCA.
 *
 * @internal not part of public API, as the determination of the record type
 *           and the resolution of relations for custom schemas are not final
 */
#[Autoconfigure(public: true)]
final readonly class RecordValueRenderer
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * @param TcaSchema|null $schema The schema of the table of the record, only needed for tables
     *                               which are not part of the global TCA, e.g. of the site configuration
     * @param array<string, true> $resolvingRecords Records ("table:uid"), whose relation labels are currently
     *                                              resolved, which are shown by their uid to stop cyclic relations
     * @param array<string, array<int, array>> $relatedRecords Already fetched and workspace overlaid rows of related
     *                                                         records by table and uid, others are fetched
     */
    public function getProcessedTitleForRecord(RecordInterface $record, ?TcaSchema $schema = null, array $resolvingRecords = [], array $relatedRecords = []): string
    {
        $schema = $this->getSchema($record, $schema);
        $row = $this->getRow($record);
        $recordSchema = $this->getRecordSchema($schema, $record);
        if (!$recordSchema->hasCapability(TcaSchemaCapability::Label)) {
            return '';
        }
        $labelCapability = $recordSchema->getCapability(TcaSchemaCapability::Label);
        if ($labelCapability->getConfiguration()['generator'] ?? false) {
            $parameters = [
                'table' => $schema->getName(),
                'row' => $row,
                'title' => '',
                'options' => $labelCapability->getConfiguration()['generatorOptions'],
            ];
            $null = null;
            GeneralUtility::callUserFunction($labelCapability->getConfiguration()['generator'], $parameters, $null);
            return (string)($parameters['title'] ?? '');
        }

        $labelFieldName = $labelCapability->getPrimaryFieldName() ?? '';
        $title = $this->getProcessedValue($schema, $recordSchema, $labelFieldName, $this->normalizeValue($row[$labelFieldName] ?? '', $this->getFieldConfiguration($schema, $recordSchema, $labelFieldName)), $record, $row, $resolvingRecords, $relatedRecords);
        if ($labelCapability->getAdditionalFieldNames() === []
            || (!$labelCapability->alwaysRenderAdditionalFields() && $title !== '')
        ) {
            return $title;
        }
        $titles = $title !== '' ? [$title] : [];
        foreach ($labelCapability->getAdditionalFieldNames() as $fieldName) {
            $additionalTitle = $this->resolveFieldValue($schema, $recordSchema, $fieldName, $record, $row, $resolvingRecords, $relatedRecords);
            if ($additionalTitle !== '') {
                $titles[] = $additionalTitle;
                if (!$labelCapability->alwaysRenderAdditionalFields()) {
                    break;
                }
            }
        }
        return implode(', ', $titles);
    }

    /**
     * Resolves the human-readable value of a single field of the record, as used for record titles.
     *
     * @param TcaSchema|null $schema The schema of the table of the record, only needed for tables
     *                               which are not part of the global TCA, e.g. of the site configuration
     * @param array<string, array<int, array>> $relatedRecords Already fetched and workspace overlaid rows of related
     *                                                         records by table and uid, others are fetched
     */
    public function getProcessedTitleForRecordField(RecordInterface $record, string $fieldName, ?TcaSchema $schema = null, array $relatedRecords = []): string
    {
        $schema = $this->getSchema($record, $schema);
        return $this->resolveFieldValue($schema, $this->getRecordSchema($schema, $record), $fieldName, $record, $this->getRow($record), [], $relatedRecords);
    }

    /**
     * @param array<string, true> $resolvingRecords
     * @param array<string, array<int, array>> $relatedRecords
     */
    private function resolveFieldValue(TcaSchema $schema, TcaSchema $recordSchema, string $fieldName, RecordInterface $record, array $row, array $resolvingRecords, array $relatedRecords): string
    {
        $value = $this->normalizeValue($row[$fieldName] ?? '', $this->getFieldConfiguration($schema, $recordSchema, $fieldName));
        if ($value === '') {
            return '';
        }
        return $this->getProcessedValue($schema, $recordSchema, $fieldName, $value, $record, $row, $resolvingRecords, $relatedRecords);
    }

    private function normalizeValue(mixed $value, array $fieldConfiguration): string|\DateTimeInterface
    {
        // A row processed by FormEngine might contain arrays, e.g. for select fields
        if (is_array($value)) {
            // FormEngine decodes the JSON payload of coordinates when fetching the row
            return ($fieldConfiguration['type'] ?? '') === 'coordinate' ? (string)json_encode($value) : '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }
        // Tags are stripped by BackendUtility::getProcessedValue() depending on the field type,
        // as e.g. "a<b" in an input field is not a tag
        return trim((string)$value);
    }

    /**
     * @param array<string, true> $resolvingRecords
     * @param array<string, array<int, array>> $relatedRecords
     */
    private function getProcessedValue(TcaSchema $schema, TcaSchema $recordSchema, string $fieldName, string|\DateTimeInterface $value, RecordInterface $record, array $row, array $resolvingRecords, array $relatedRecords): string
    {
        // Stripping tags, e.g. of text fields, might leave whitespace only
        return trim((string)(BackendUtility::getProcessedValueForRecordTitle(
            $schema->getName(),
            $fieldName,
            $value,
            // Relations of not yet persisted records can not be resolved by their "NEW..." uid
            $record->getUid(),
            $record->getPid(),
            $row,
            $this->getFieldConfiguration($schema, $recordSchema, $fieldName),
            $resolvingRecords,
            $relatedRecords
        ) ?? ''));
    }

    private function getFieldConfiguration(TcaSchema $schema, TcaSchema $recordSchema, string $fieldName): array
    {
        if ($recordSchema->hasField($fieldName)) {
            return $recordSchema->getField($fieldName)->getConfiguration();
        }
        if ($schema->hasField($fieldName)) {
            return $schema->getField($fieldName)->getConfiguration();
        }
        return [];
    }

    private function getRow(RecordInterface $record): array
    {
        $rawRecord = $record->getRawRecord();
        $row = $rawRecord->toArray();
        // Not yet persisted records keep their "NEW..." uid in the properties
        if ($rawRecord->has('uid')) {
            $row['uid'] = $rawRecord->get('uid');
        }
        return $row;
    }

    private function getRecordSchema(TcaSchema $schema, RecordInterface $record): TcaSchema
    {
        $recordType = $record->getRecordType();
        if ($recordType !== null && $schema->supportsSubSchema() && $schema->hasSubSchema($recordType)) {
            return $schema->getSubSchema($recordType);
        }
        return $schema;
    }

    private function getSchema(RecordInterface $record, ?TcaSchema $schema): TcaSchema
    {
        if ($schema === null) {
            return $this->tcaSchemaFactory->get($record->getMainType());
        }
        // Also prevents the schema of a record type, whose name contains the record type
        if ($schema->getName() !== $record->getMainType()) {
            throw new \InvalidArgumentException(
                'The schema "' . $schema->getName() . '" is not the schema of the table "' . $record->getMainType() . '" of the record.',
                1791409498
            );
        }
        return $schema;
    }
}
