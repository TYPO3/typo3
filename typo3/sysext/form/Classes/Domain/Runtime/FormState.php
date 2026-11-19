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

/*
 * Inspired by and partially taken from the Neos.Form package (www.neos.io)
 */

namespace TYPO3\CMS\Form\Domain\Runtime;

use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\Exception\MissingArrayPathException;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\PseudoFileReference;

/**
 * The current state of the form which is attached to the {@link FormRuntime}
 * and saved in a session or the client.
 *
 * Scope: frontend
 * **This class is NOT meant to be sub classed by developers.**
 * @internal
 */
class FormState
{
    /**
     * Constant which means that we are currently not on any page; i.e. the form
     * has never rendered before.
     */
    public const NOPAGE = -1;

    /**
     * The last displayed page index
     *
     * @var int
     */
    protected $lastDisplayedPageIndex = self::NOPAGE;

    /**
     * @var array
     */
    protected $formValues = [];

    /**
     * @var array<int, string> honeypot element identifiers, indexed by page index
     */
    protected array $honeypotNames = [];

    /**
     * @return bool FALSE if the form has never been submitted before, TRUE otherwise
     */
    public function isFormSubmitted(): bool
    {
        return $this->lastDisplayedPageIndex !== self::NOPAGE;
    }

    public function getLastDisplayedPageIndex(): int
    {
        return $this->lastDisplayedPageIndex;
    }

    public function setLastDisplayedPageIndex(int $lastDisplayedPageIndex)
    {
        $this->lastDisplayedPageIndex = $lastDisplayedPageIndex;
    }

    public function getFormValues(): array
    {
        return $this->formValues;
    }

    /**
     * @param mixed $value
     */
    public function setFormValue(string $propertyPath, $value)
    {
        $this->formValues = ArrayUtility::setValueByPath(
            $this->formValues,
            $propertyPath,
            $value,
            '.'
        );
    }

    /**
     * @return mixed
     */
    public function getFormValue(string $propertyPath)
    {
        try {
            return ArrayUtility::getValueByPath($this->formValues, $propertyPath, '.');
        } catch (MissingArrayPathException $exception) {
            return null;
        }
    }

    /**
     * Removes uploaded files that no longer exist, see PseudoFileReference::isResourceMissing()
     *
     * @return list<string> property paths of the form values a file was removed from
     */
    public function removeMissingFiles(): array
    {
        $removedPropertyPaths = [];
        $this->formValues = $this->removeMissingFilesFromValues($this->formValues, '', $removedPropertyPaths);
        return $removedPropertyPaths;
    }

    /**
     * @param list<string> $removedPropertyPaths
     */
    private function removeMissingFilesFromValues(array $values, string $parentPath, array &$removedPropertyPaths): array
    {
        foreach ($values as $key => $value) {
            $propertyPath = $parentPath . $key;
            if ($value instanceof PseudoFileReference && $value->isResourceMissing()) {
                $values[$key] = null;
                $removedPropertyPaths[] = $propertyPath;
            } elseif ($value instanceof ObjectStorage) {
                $existingFiles = new ObjectStorage();
                foreach ($value as $file) {
                    if (!$file instanceof PseudoFileReference || !$file->isResourceMissing()) {
                        $existingFiles->attach($file);
                    }
                }
                if ($existingFiles->count() !== $value->count()) {
                    $values[$key] = $existingFiles;
                    $removedPropertyPaths[] = $propertyPath;
                }
            } elseif (is_array($value)) {
                $values[$key] = $this->removeMissingFilesFromValues($value, $propertyPath . '.', $removedPropertyPaths);
            }
        }
        return $values;
    }

    public function getHoneypotName(int $pageIndex): ?string
    {
        return $this->honeypotNames[$pageIndex] ?? null;
    }

    public function setHoneypotName(int $pageIndex, string $honeypotName): void
    {
        $this->honeypotNames[$pageIndex] = $honeypotName;
    }
}
