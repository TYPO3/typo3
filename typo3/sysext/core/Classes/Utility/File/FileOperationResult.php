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

/**
 * Collects the outcomes of one operation on several files or folders, so they
 * can be reported as one notification per kind of outcome instead of one per
 * file or folder. The operation is the command name, such as "delete", and
 * the prefix of the summary labels in file_operations.xlf.
 *
 * @internal
 */
final class FileOperationResult
{
    /**
     * @var list<FileOperationOutcome>
     */
    private array $succeeded = [];

    /**
     * @var list<FileOperationOutcome>
     */
    private array $failed = [];

    /**
     * @var list<FileOperationOutcome>
     */
    private array $notices = [];

    public function __construct(
        public readonly string $operation,
    ) {}

    public function addSucceeded(FileOperationOutcome $outcome): void
    {
        $this->succeeded[] = $outcome;
    }

    public function addFailed(FileOperationOutcome $outcome): void
    {
        $this->failed[] = $outcome;
    }

    public function addNotice(FileOperationOutcome $outcome): void
    {
        $this->notices[] = $outcome;
    }

    /**
     * @return list<FileOperationOutcome>
     */
    public function getSucceeded(): array
    {
        return $this->succeeded;
    }

    /**
     * @return list<FileOperationOutcome>
     */
    public function getFailed(): array
    {
        return $this->failed;
    }

    /**
     * @return list<FileOperationOutcome>
     */
    public function getNotices(): array
    {
        return $this->notices;
    }
}
