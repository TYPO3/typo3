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

namespace TYPO3\CMS\Core\DataHandling\Localization;

use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Field\FieldTranslationBehaviour;
use TYPO3\CMS\Core\Schema\TcaSchema;

/**
 * Tells whether DataHandler takes the value of a field of a translated record
 * from its parent or source record, and thus ignores a value submitted for it.
 * This mirrors what DataMapProcessor strips from a data map: fields with
 * l10n_mode=exclude, and fields with allowLanguageSynchronization whose
 * l10n_state is not "custom".
 *
 * @internal
 */
final readonly class SynchronizedTranslationField
{
    public function isSynchronized(TcaSchema $schema, string $fieldName, array $row): bool
    {
        if (!$schema->isLanguageAware() || !$schema->hasField($fieldName)) {
            return false;
        }
        $translationOriginPointerField = $schema->getCapability(TcaSchemaCapability::Language)->getTranslationOriginPointerField()->getName();
        if ((int)($row[$translationOriginPointerField] ?? 0) <= 0) {
            return false;
        }
        $field = $schema->getField($fieldName);
        if ($field->getTranslationBehaviour() === FieldTranslationBehaviour::Excluded) {
            return true;
        }
        if (empty($field->getConfiguration()['behaviour']['allowLanguageSynchronization'])) {
            return false;
        }
        $state = State::fromJSON($schema->getName(), $row['l10n_state'] ?? null);
        return $state !== null && !$state->isCustomState($fieldName);
    }
}
