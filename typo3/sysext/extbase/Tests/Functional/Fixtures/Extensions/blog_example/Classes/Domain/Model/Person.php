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

namespace TYPO3Tests\BlogExample\Domain\Model;

use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Core\Country\Country;
use TYPO3\CMS\Extbase\Attribute\ORM\Cascade;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * A person - acting as author
 */
class Person extends AbstractEntity
{
    protected string $firstname = '';

    protected string $lastname = '';

    protected string $email = '';

    protected ?Country $country = null;

    protected ?Coordinate $coordinate = null;

    protected Enum\Salutation $salutation = Enum\Salutation::NONE;

    protected ?Enum\AgeGroup $ageGroup = null;

    protected ?int $age = null;

    #[Cascade('remove')]
    protected ?FileReference $avatar = null;

    protected ?FileReference $photo = null;

    protected ?Tag $mainTag = null;

    protected ?Tag $pinnedTag = null;

    /**
     * @var ObjectStorage<Tag>
     */
    protected ObjectStorage $tags;

    /**
     * @var ObjectStorage<Tag>
     */
    protected ObjectStorage $tagsSpecial;

    public function __construct(string $firstname = '', string $lastname = '', string $email = '')
    {
        $this->setFirstname($firstname);
        $this->setLastname($lastname);
        $this->setEmail($email);

        $this->tags = new ObjectStorage();
        $this->tagsSpecial = new ObjectStorage();
    }

    public function setFirstname(string $firstname): void
    {
        $this->firstname = $firstname;
    }

    public function getFirstname(): string
    {
        return $this->firstname;
    }

    public function setLastname(string $lastname): void
    {
        $this->lastname = $lastname;
    }

    public function getLastname(): string
    {
        return $this->lastname;
    }

    public function getFullName(): string
    {
        return $this->firstname . ' ' . $this->lastname;
    }

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setPhoto(?FileReference $photo): void
    {
        $this->photo = $photo;
    }

    public function getPhoto(): ?FileReference
    {
        return $this->photo;
    }

    public function getSalutation(): Enum\Salutation
    {
        return $this->salutation;
    }

    public function setSalutation(Enum\Salutation $salutation): void
    {
        $this->salutation = $salutation;
    }

    public function getAgeGroup(): ?Enum\AgeGroup
    {
        return $this->ageGroup;
    }

    public function setAgeGroup(?Enum\AgeGroup $ageGroup): void
    {
        $this->ageGroup = $ageGroup;
    }

    public function getAge(): ?int
    {
        return $this->age;
    }

    public function setAge(?int $age): void
    {
        $this->age = $age;
    }

    /**
     * @return ObjectStorage<Tag>
     */
    public function getTags(): ObjectStorage
    {
        return $this->tags;
    }

    /**
     * @param ObjectStorage<Tag> $tags
     */
    public function setTags(ObjectStorage $tags): void
    {
        $this->tags = $tags;
    }

    public function addTag(Tag $tag): void
    {
        $this->tags->attach($tag);
    }

    public function removeTag(Tag $tag): void
    {
        $this->tags->detach($tag);
    }

    /**
     * @return ObjectStorage<Tag>
     */
    public function getTagsSpecial(): ObjectStorage
    {
        return $this->tagsSpecial;
    }

    /**
     * @param ObjectStorage<Tag> $tagsSpecial
     */
    public function setTagsSpecial(ObjectStorage $tagsSpecial): void
    {
        $this->tagsSpecial = $tagsSpecial;
    }

    public function addTagSpecial(Tag $tag): void
    {
        $this->tagsSpecial->attach($tag);
    }

    public function removeTagSpecial(Tag $tag): void
    {
        $this->tagsSpecial->detach($tag);
    }

    public function getCountry(): ?Country
    {
        return $this->country;
    }

    public function setCountry(?Country $country): void
    {
        $this->country = $country;
    }

    public function getAvatar(): ?FileReference
    {
        return $this->avatar;
    }

    public function setAvatar(?FileReference $avatar): void
    {
        $this->avatar = $avatar;
    }

    public function getMainTag(): ?Tag
    {
        return $this->mainTag;
    }

    public function setMainTag(?Tag $mainTag): void
    {
        $this->mainTag = $mainTag;
    }

    public function getPinnedTag(): ?Tag
    {
        return $this->pinnedTag;
    }

    public function setPinnedTag(?Tag $pinnedTag): void
    {
        $this->pinnedTag = $pinnedTag;
    }

    public function getCoordinate(): ?Coordinate
    {
        return $this->coordinate;
    }

    public function setCoordinate(?Coordinate $coordinate): void
    {
        $this->coordinate = $coordinate;
    }
}
