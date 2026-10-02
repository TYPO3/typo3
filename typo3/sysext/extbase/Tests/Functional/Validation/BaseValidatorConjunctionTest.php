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
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Administrator;
use TYPO3Tests\BlogExample\Domain\Model\Blog;
use TYPO3Tests\BlogExample\Domain\Model\Category;
use TYPO3Tests\BlogExample\Domain\Model\FrontendUserGroup;

final class BaseValidatorConjunctionTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase'];
    protected array $testExtensionsToLoad = ['typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BaseValidatorConjunctionTestImport.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
    }

    #[Test]
    public function modelWithOnlyCollectionsOfElementsWithoutValidatorsHasNoBaseValidators(): void
    {
        $subject = $this->get(ValidatorResolver::class);

        self::assertCount(0, $subject->getBaseValidatorConjunction(FrontendUserGroup::class));
        self::assertCount(0, $subject->getBaseValidatorConjunction(Administrator::class));
    }

    #[Test]
    public function lazyRelationToModelWithoutValidatorsIsNotInitializedByValidation(): void
    {
        $blog = new Blog();
        $blog->setTitle('Blog');
        $lazyAdministrator = $this->get(DataMapper::class)->fetchRelated($blog, 'administrator', 1);
        self::assertInstanceOf(Administrator::class, $lazyAdministrator);
        $blog->setAdministrator($lazyAdministrator);

        $result = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(Blog::class)->validate($blog);

        self::assertFalse($result->hasErrors());
        $administrator = $blog->getAdministrator();
        self::assertTrue(new \ReflectionClass(Administrator::class)->isUninitializedLazyObject($administrator));
    }

    #[Test]
    public function collectionOfElementsWithValidatorsIsStillValidated(): void
    {
        $blog = new Blog();
        $blog->setTitle('Blog');
        $blog->addCategory(new Category());

        $result = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(Blog::class)->validate($blog);

        self::assertTrue($result->forProperty('categories')->hasErrors());
    }
}
