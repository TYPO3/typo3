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

namespace TYPO3\CMS\Redirects\Import;

/**
 * State of a single line on its way through the redirect import pipeline.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
enum RedirectImportItemState: string
{
    /** Freshly parsed, not analyzed yet. */
    case Pending = 'pending';

    /** Resolved, no collision, permissions granted - ready to be written. */
    case Importable = 'importable';

    /** Written to the database. */
    case Created = 'created';

    /** The source points to itself. */
    case SourceEqualsTarget = 'sourceEqualsTarget';

    /** A redirect for that source exists already, pointing to the very same target. */
    case DuplicateIdentical = 'duplicateIdentical';

    /** A redirect for that source exists already, but points somewhere else. */
    case DuplicateConflicting = 'duplicateConflicting';

    /** No site matches and the target is not an absolute URL either. */
    case TargetNotResolvable = 'targetNotResolvable';

    /** Empty, unparsable, or not usable as a source path. */
    case InvalidSource = 'invalidSource';

    /** The RedirectPermissionGuard rejected the source host, the target or a required field. */
    case PermissionDenied = 'permissionDenied';

    /** The DataHandler refused to write the record. */
    case Failed = 'failed';

    public function isImportable(): bool
    {
        return $this === self::Importable;
    }

    /**
     * Bootstrap context, used for the badge in the preview and result views.
     */
    public function getSeverity(): string
    {
        return match ($this) {
            self::Created => 'success',
            self::Pending, self::Importable => 'info',
            self::SourceEqualsTarget, self::DuplicateIdentical, self::DuplicateConflicting => 'warning',
            self::TargetNotResolvable, self::InvalidSource, self::PermissionDenied, self::Failed => 'danger',
        };
    }

    /**
     * Translation key within Resources/Private/Language/Modules/redirects_import.xlf
     */
    public function getLabelIdentifier(): string
    {
        return 'state.' . $this->value;
    }
}
