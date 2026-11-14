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

namespace TYPO3\CMS\Core\Utility\File;

use TYPO3\CMS\Core\Messaging\FlashMessage;

/**
 * What happened to one file or folder of a file operation. The message is
 * shown as it is when the outcome is the only one of its kind, the reason
 * groups failures when several are summarized.
 *
 * @internal
 */
final readonly class FileOperationOutcome
{
    public function __construct(
        public string $identifier,
        public bool $isFolder,
        public FlashMessage $message,
        public string $reason = '',
    ) {}
}
