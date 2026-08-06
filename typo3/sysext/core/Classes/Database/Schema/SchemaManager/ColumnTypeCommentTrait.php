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
use Doctrine\DBAL\Types\Type;

/**
 * Restores the column comment based Doctrine type override that doctrine/dbal removed with v4.
 *
 * A column comment may carry a `(DC2Type:<name>)` hint. It is written whenever the platform has no
 * distinguishable native declaration for a Doctrine type, and it is the only way to map the column
 * back to that type on introspection. doctrine/dbal 3 resolved the hint inside
 * {@see \Doctrine\DBAL\Schema\AbstractSchemaManager}; since v4 nothing does, so TYPO3 applies it
 * while post-processing the metadata rows.
 *
 * Adopted from the removed doctrine/dbal 3 implementation:
 * - https://github.com/doctrine/dbal/blob/61446f07fcb522414d6cfd8b1c3e5f9e18c579ba/src/Schema/AbstractSchemaManager.php#L1730-L1773
 *
 * @internal for use in the TYPO3 metadata provider decorators, not part of the public Core API.
 */
trait ColumnTypeCommentTrait
{
    /**
     * Apply a `(DC2Type:<name>)` hint from the column comment as the column type and strip the hint
     * from the comment afterwards. Columns without a hint are left untouched.
     */
    protected function applyTypeFromColumnComment(Column $column): Column
    {
        $comment = $column->getComment();
        if ($comment === '' || preg_match('(\(DC2Type:(((?!\)).)+)\))', $comment, $matches) !== 1) {
            return $column;
        }
        $typeName = $matches[1];
        if (!Type::hasType($typeName)) {
            // An unknown type hint must not break introspection - the column keeps the type the
            // platform derived from its database type.
            return $column;
        }
        $column->setType(Type::getType($typeName));
        $column->setComment(str_replace('(DC2Type:' . $typeName . ')', '', $comment));
        return $column;
    }
}
