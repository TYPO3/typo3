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

namespace TYPO3\CMS\Core\Schema;

use TYPO3\CMS\Core\Schema\Exception\UndefinedFieldException;
use TYPO3\CMS\Core\Schema\Field\FieldCollection;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;

/**
 * Resolves the field definitions that apply to a database row of a TCA table:
 * the fields of the sub schema of the record type, which include the
 * "columnsOverrides" of the type.
 *
 * A sub schema only contains the fields listed in the "showitem" of its type.
 * All other fields, and all fields of a row without a known record type, are
 * taken from the base schema.
 *
 * @internal not part of the public TYPO3 Core API
 */
final readonly class RecordFieldResolver
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private RecordTypeResolver $recordTypeResolver,
    ) {}

    /**
     * @throws UndefinedFieldException if the table does not define the field
     */
    public function getField(TcaSchema|string $schema, string $fieldName, array $row): FieldTypeInterface
    {
        $schema = $this->resolveSchema($schema);
        $subSchema = $this->getSubSchema($schema, $row);
        if ($subSchema !== null && $subSchema->hasField($fieldName)) {
            return $subSchema->getField($fieldName);
        }
        return $schema->getField($fieldName);
    }

    /**
     * All fields of the table, each taken from the sub schema of the record type if it lists the field.
     */
    public function getFields(TcaSchema|string $schema, array $row): FieldCollection
    {
        $schema = $this->resolveSchema($schema);
        $subSchema = $this->getSubSchema($schema, $row);
        if ($subSchema === null) {
            return $schema->getFields();
        }
        $fields = [];
        foreach ($schema->getFields() as $fieldName => $field) {
            $fields[$fieldName] = $subSchema->hasField($fieldName) ? $subSchema->getField($fieldName) : $field;
        }
        return new FieldCollection($fields);
    }

    /**
     * Whether a record type of the table overrides the configuration of a field. If not, every
     * row uses the field configuration of the base schema and its record type does not matter.
     */
    public function hasColumnsOverrides(TcaSchema|string $schema): bool
    {
        $schema = $this->resolveSchema($schema);
        if (!$schema->supportsSubSchema()) {
            return false;
        }
        foreach ($schema->getSubSchemata() as $subSchema) {
            if (($subSchema->getRawConfiguration()['columnsOverrides'] ?? []) !== []) {
                return true;
            }
        }
        return false;
    }

    private function resolveSchema(TcaSchema|string $schema): TcaSchema
    {
        return $schema instanceof TcaSchema ? $schema : $this->tcaSchemaFactory->get($schema);
    }

    private function getSubSchema(TcaSchema $schema, array $row): ?TcaSchema
    {
        $recordType = $this->recordTypeResolver->getRecordType($schema->getName(), $row);
        return $recordType !== null ? $schema->getSubSchema($recordType) : null;
    }
}
