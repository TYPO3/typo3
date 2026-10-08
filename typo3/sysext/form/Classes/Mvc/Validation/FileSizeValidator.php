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

namespace TYPO3\CMS\Form\Mvc\Validation;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\PseudoFile;
use TYPO3\CMS\Form\Mvc\Validation\Exception\InvalidValidationOptionsException;

/**
 * Validator for countable types
 *
 * Scope: frontend
 * @internal
 */
final class FileSizeValidator extends AbstractValidator implements ObjectStorageElementValidatorInterface
{
    /**
     * @var array
     */
    protected $supportedOptions = [
        'minimum' => ['0B', 'The minimum file size to accept', 'string'],
        'maximum' => [PHP_INT_MAX . 'B', 'The maximum file size to accept', 'string'],
    ];

    /**
     * The given value is valid
     *
     * @param mixed $resource
     */
    public function isValid(mixed $resource): void
    {
        $this->validateOptions();
        if ($resource instanceof FileReference) {
            $fileSize = $resource->getOriginalResource()->getSize();
        } elseif ($resource instanceof File) {
            $fileSize = $resource->getSize();
        } elseif ($resource instanceof PseudoFile) {
            $fileSize = $resource->getSize();
        } else {
            $this->addError(
                $this->translateErrorMessage(
                    'validation.error.1505303626',
                    'form'
                ),
                1505303626
            );
            return;
        }

        $minFileSize = $this->getBytesFromOption('minimum');
        $maxFileSize = $this->getBytesFromOption('maximum');

        $labels = ' Bytes| Kilobyte| Megabyte| Gigabyte';
        if ($fileSize < $minFileSize) {
            $formattedMinFileSize = GeneralUtility::formatSize($minFileSize, $labels, 0, null, $this->getRequest()?->getAttribute('language')?->getLocale());
            $this->addError(
                $this->translateErrorMessage(
                    'validation.error.1505305752',
                    'form',
                    [$formattedMinFileSize]
                ),
                1505305752,
                [$formattedMinFileSize]
            );
        }
        if ($fileSize > $maxFileSize) {
            $formattedMaxFileSize = GeneralUtility::formatSize($maxFileSize, $labels, 0, null, $this->getRequest()?->getAttribute('language')?->getLocale());
            $this->addError(
                $this->translateErrorMessage(
                    'validation.error.1505305753',
                    'form',
                    [$formattedMaxFileSize]
                ),
                1505305753,
                [$formattedMaxFileSize]
            );
        }
    }

    /**
     * Checks if this validator is correctly configured
     *
     * @throws InvalidValidationOptionsException if the configured validation options are incorrect
     */
    private function validateOptions(): void
    {
        if (!preg_match('/^(\d*\.?\d+)(B|K|M|G)$/i', $this->options['minimum'])) {
            throw new InvalidValidationOptionsException('The option "minimum" has an invalid format. Valid formats are something like this: "10B|K|M|G".', 1505304205);
        }
        if (!preg_match('/^(\d*\.?\d+)(B|K|M|G)$/i', $this->options['maximum'])) {
            throw new InvalidValidationOptionsException('The option "maximum" has an invalid format. Valid formats are something like this: "10B|K|M|G".', 1505304206);
        }
    }

    private function getBytesFromOption(string $optionName): int
    {
        $size = rtrim(strtoupper($this->options[$optionName]), 'B');
        if (!str_contains($size, '.')) {
            return ini_parse_quantity($size);
        }
        trigger_error(
            'Using decimal values like "' . $this->options[$optionName] . '" for the option "' . $optionName . '" of '
            . self::class . ' is deprecated since TYPO3 v15 and will stop working in TYPO3 v16.'
            . ' Use a whole number with a smaller unit instead, for example "1536K" instead of "1.5M".',
            E_USER_DEPRECATED
        );
        $bytes = (float)$size * match (substr($size, -1)) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
        return $bytes >= PHP_INT_MAX ? PHP_INT_MAX : (int)$bytes;
    }
}
