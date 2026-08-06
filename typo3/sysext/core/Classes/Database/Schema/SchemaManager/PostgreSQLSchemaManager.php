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

namespace TYPO3\CMS\Core\Database\Schema\SchemaManager;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager as DoctrinePostgreSQLSchemaManager;

/**
 * Extends the doctrine PostgreSQLSchemaManager to restore the column comment based Doctrine type
 * override that `doctrine/dbal 4` removed.
 *
 * @internal not part of the public Core API.
 */
class PostgreSQLSchemaManager extends DoctrinePostgreSQLSchemaManager
{
    use ColumnTypeCommentTrait;
    use IntrospectedTablePostProcessingTrait;

    /**
     * @param list<Column> $columns
     * @return list<Column>
     */
    protected function processIntrospectedColumns(string $tableName, array $columns): array
    {
        foreach ($columns as $column) {
            $this->applyTypeFromColumnComment($column);
        }
        return $columns;
    }
}
