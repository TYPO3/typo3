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

namespace TYPO3Tests\TestValidators\Domain\Model;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Fixture model with a collection of core File objects, which gets a CollectionValidator.
 */
class ModelWithCoreFileCollectionProperty extends AbstractEntity
{
    /**
     * @var ObjectStorage<File>
     */
    protected ObjectStorage $files;

    public function __construct()
    {
        $this->files = new ObjectStorage();
    }

    /**
     * @return ObjectStorage<File>
     */
    public function getFiles(): ObjectStorage
    {
        return $this->files;
    }

    public function addFile(File $file): void
    {
        $this->files->attach($file);
    }
}
