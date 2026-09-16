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

namespace TYPO3\CMS\Extbase\Tests\Functional\Validation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Post;

final class RecursiveValidationTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    #[Test]
    public function errorOfTheValidatedObjectIsReportedWithoutANestedObject(): void
    {
        $post = new Post();
        $post->setTitle('ab');
        $post->setContent('a perfectly valid content');
        $post->setDate(new \DateTime());

        $validator = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(Post::class);

        self::assertSame(['title'], array_keys($validator->validate($post)->getFlattenedErrors()));
    }

    #[Test]
    public function errorOfTheValidatedObjectSurvivesValidationOfANestedObjectOfTheSameType(): void
    {
        $relatedPost = new Post();
        $relatedPost->setTitle('a perfectly valid title');
        $relatedPost->setContent('a perfectly valid content');
        $relatedPost->setDate(new \DateTime());

        $post = new Post();
        $post->setTitle('ab');
        $post->setContent('a perfectly valid content');
        $post->setDate(new \DateTime());
        $post->addRelatedPost($relatedPost);

        $validator = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(Post::class);

        self::assertSame(['title'], array_keys($validator->validate($post)->getFlattenedErrors()));
    }
}
