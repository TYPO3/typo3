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

use TYPO3\CMS\Extbase\Attribute\ORM\Cascade;
use TYPO3\CMS\Extbase\Attribute\ORM\Lazy;
use TYPO3\CMS\Extbase\Attribute\Validate;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * A blog
 */
class Blog extends AbstractEntity
{
    /**
     * The blog's title.
     */
    #[Validate(validator: 'NotEmpty')]
    #[Validate(validator: 'StringLength', options: ['minimum' => 1, 'maximum' => 80])]
    protected string $title = '';

    /**
     * The blog's subtitle
     */
    private ?string $subtitle = null;

    /**
     * A short description of the blog
     */
    #[Validate(validator: 'StringLength', options: ['minimum' => 1, 'maximum' => 150])]
    protected string $description = '';

    /**
     * A logo
     *
     * @var ObjectStorage<FileReference>
     */
    protected ObjectStorage $logo;

    /**
     * The posts of this blog
     *
     * @var ObjectStorage<Post>
     */
    #[Lazy]
    #[Cascade('remove')]
    protected ObjectStorage $posts;

    #[Lazy]
    protected ?Post $featuredPost = null;

    /**
     * @var ObjectStorage<Post>
     */
    protected ObjectStorage $pinnedPosts;

    /**
     * @var ObjectStorage<Category>
     */
    protected ObjectStorage $categories;

    /**
     * The blog's administrator
     */
    #[Lazy]
    protected Administrator|LazyLoadingProxy|null $administrator = null;

    /**
     * Transient state without a TCA column
     */
    protected string $draftNote = '';

    /**
     * Transient state without a TCA column, private on purpose
     */
    private string $editToken = '';

    public function __construct()
    {
        $this->posts = new ObjectStorage();
        $this->pinnedPosts = new ObjectStorage();
        $this->categories = new ObjectStorage();
        $this->logo = new ObjectStorage();
    }

    public function setDraftNote(string $draftNote): void
    {
        $this->draftNote = $draftNote;
    }

    public function getDraftNote(): string
    {
        return $this->draftNote;
    }

    public function setEditToken(string $editToken): void
    {
        $this->editToken = $editToken;
    }

    public function getEditToken(): string
    {
        return $this->editToken;
    }

    public function setSubtitle(?string $subtitle): void
    {
        $this->subtitle = $subtitle;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @param ObjectStorage<FileReference> $logo
     */
    public function setLogo(ObjectStorage $logo): void
    {
        $this->logo = $logo;
    }

    /**
     * @return ObjectStorage<FileReference>
     */
    public function getLogo(): ObjectStorage
    {
        return $this->logo;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function addPost(Post $post): void
    {
        $this->posts->attach($post);
    }

    public function removePost(Post $postToRemove): void
    {
        $this->posts->detach($postToRemove);
    }

    public function removeAllPosts(): void
    {
        $this->posts = new ObjectStorage();
    }

    /**
     * @param ObjectStorage<Post> $posts
     */
    public function setPosts(ObjectStorage $posts): void
    {
        $this->posts = $posts;
    }

    /**
     * @return ObjectStorage<Post>
     */
    public function getPosts(): ObjectStorage
    {
        return $this->posts;
    }

    /**
     * @return ObjectStorage<Post>
     */
    public function getPinnedPosts(): ObjectStorage
    {
        return $this->pinnedPosts;
    }

    public function getFeaturedPost(): ?Post
    {
        return $this->featuredPost;
    }

    public function setFeaturedPost(?Post $featuredPost): void
    {
        $this->featuredPost = $featuredPost;
    }

    public function addCategory(Category $category): void
    {
        $this->categories->attach($category);
    }

    /**
     * @param ObjectStorage<Category> $categories
     */
    public function setCategories(ObjectStorage $categories): void
    {
        $this->categories = $categories;
    }

    /**
     * @return ObjectStorage<Category>
     */
    public function getCategories(): ObjectStorage
    {
        return $this->categories;
    }

    public function removeCategory(Category $category): void
    {
        $this->categories->detach($category);
    }

    public function setAdministrator(Administrator $administrator): void
    {
        $this->administrator = $administrator;
    }

    public function getAdministrator(): Administrator|LazyLoadingProxy|null
    {
        return $this->administrator;
    }
}
