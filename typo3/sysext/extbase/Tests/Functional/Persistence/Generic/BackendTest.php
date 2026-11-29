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

namespace TYPO3\CMS\Extbase\Tests\Functional\Persistence\Generic;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Backend;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Persistence\Generic\Session;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Administrator;
use TYPO3Tests\BlogExample\Domain\Model\Blog;
use TYPO3Tests\BlogExample\Domain\Model\DateExample;
use TYPO3Tests\BlogExample\Domain\Model\Post;
use TYPO3Tests\BlogExample\Domain\Model\Tag;
use TYPO3Tests\BlogExample\Domain\Model\UntypedPropertyExample;

final class BackendTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(ConfigurationManagerInterface::class)->setRequest(
            new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
        );
    }

    public static function getPlainValueMapsDateTimeDataProvider(): \Generator
    {
        yield 'persists null for nullable native DateTime' => [
            'property' => 'datetimeDatetime',
            'model' => DateExample::class,
            'field' => 'datetime_datetime',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => null,
            'expected' => null,
        ];
        yield 'persists null for nullable integer DateTime' => [
            'property' => 'datetimeInt',
            'model' => DateExample::class,
            'field' => 'datetime_int',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => null,
            'expected' => null,
        ];
        yield 'persists DateTime for native DateTime' => [
            'property' => 'datetimeDatetime',
            'model' => DateExample::class,
            'field' => 'datetime_datetime',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => new \DateTime('2025-01-21T15:10:03Z'),
            'expected' => '2025-01-21 15:10:03',
        ];
        yield 'persists DateTime for integer DateTime' => [
            'property' => 'datetimeInt',
            'model' => DateExample::class,
            'field' => 'datetime_int',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => new \DateTime('2025-01-21T15:10:03Z'),
            // date --date=2025-01-21T15:10:03Z +%s
            'expected' => 1737472203,
        ];
        yield 'persists DateTime with non localtime offset for native DateTime' => [
            'property' => 'datetimeDatetime',
            'model' => DateExample::class,
            'field' => 'datetime_datetime',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => new \DateTime('2025-01-21T15:10:03+03:00'),
            'expected' => '2025-01-21 12:10:03',
        ];
        yield 'persists DateTime with non localtime for integer DateTime' => [
            'property' => 'datetimeInt',
            'model' => DateExample::class,
            'field' => 'datetime_int',
            'table' => 'tx_blogexample_domain_model_dateexample',
            'value' => new \DateTime('2025-01-21T15:10:03+03:00'),
            // date --date=2025-01-21T15:10:03+03:00 +%s
            'expected' => 1737461403,
        ];
    }

    #[DataProvider('getPlainValueMapsDateTimeDataProvider')]
    #[Test]
    public function getPlainValueMapsDateTime(
        string $property,
        string $model,
        string $field,
        string $table,
        ?\DateTimeInterface $value,
        string|int|null $expected,
    ): void {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/getPlainValueMapsDateTimeImport.csv');
        $date = $this->get(PersistenceManager::class)->getObjectByIdentifier(1, $model);
        $date->{'set' . ucfirst($property)}($value);
        $changedEntities = new ObjectStorage();
        $changedEntities->attach($date);
        $backend = $this->get(Backend::class);
        $backend->setChangedEntities($changedEntities);
        $backend->commit();

        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select($field)
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();
        self::assertNotFalse($row);
        self::assertEquals($expected, $row[$field]);
    }

    #[Test]
    public function persistingNullForPropertyWithoutTypeStoresNull(): void
    {
        $persistenceManager = $this->get(PersistenceManager::class);
        $example = new UntypedPropertyExample();
        $example->setUntyped('value');
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $example->setUntyped(null);
        $persistenceManager->update($example);
        $persistenceManager->persistAll();

        $table = 'tx_blogexample_domain_model_untypedpropertyexample';
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder->select('untyped')->from($table)->executeQuery()->fetchAllAssociative();
        self::assertSame([['untyped' => null]], $rows);
    }

    #[Test]
    public function insertRelationInRelationtableSetsMmMatchFieldsInRow(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/insertRelationInRelationtableSetsMmMatchFieldsInRowImport.csv');
        /** @var Post $post */
        $post = $this->get(PersistenceManager::class)->getObjectByIdentifier(1, Post::class);
        $tagToAttach = $this->get(PersistenceManager::class)->getObjectByIdentifier(2, Tag::class);
        $post->addTag($tagToAttach);
        $changedEntities = new ObjectStorage();
        $changedEntities->attach($post);
        $subject = $this->get(Backend::class);
        $subject->setChangedEntities($changedEntities);
        $subject->commit();
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/BackendTest/insertRelationInRelationtableSetsMmMatchFieldsInRowAssertion.csv');
    }

    #[Test]
    public function getIdentifierByObjectWithStringInsteadOfObjectReturnsNull(): void
    {
        $subject = $this->get(Backend::class);
        self::assertNull($subject->getIdentifierByObject('thisIsAString')); // @phpstan-ignore argument.type (intentionally passing string to test error handling)
    }

    #[Test]
    public function getIdentifierByObjectReturnsIdentifierForNonLazyObject(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/getIdentifierByObjectReturnsIdentifierForNonLazyObjectImport.csv');
        /** @var Post $post */
        $post = $this->get(PersistenceManager::class)->getObjectByIdentifier(1, Post::class);
        $session = $this->get(Session::class);
        $session->registerObject($post, '1');
        $subject = $this->get(Backend::class);
        $subject->getIdentifierByObject($post);
        self::assertSame('1', $subject->getIdentifierByObject($post));
    }

    #[Test]
    public function getIdentifierByObjectReturnsIdentifierForLazyObject(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/getIdentifierByObjectReturnsIdentifierForLazyObjectImport.csv');
        $administrator = $this->get(PersistenceManager::class)->getObjectByIdentifier(1, Administrator::class);
        $session = $this->get(Session::class);
        $session->registerObject($administrator, '1');
        $blog = $this->get(PersistenceManager::class)->getObjectByIdentifier(1, Blog::class);
        $administratorLazyLoadingProxy = $blog->getAdministrator();
        $subject = $this->get(Backend::class);
        self::assertSame('1', $subject->getIdentifierByObject($administratorLazyLoadingProxy));
    }

    /**
     * None of the relations is loaded before the move, and the comment is a child of a child. The post model throws in
     * `setPid()`: Extbase sets the new pid of the moved posts by reflection.
     */
    #[Test]
    public function movingEntityMovesInlineChildren(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/movingEntityImport.csv');
        $persistenceManager = $this->get(PersistenceManager::class);
        /** @var Blog $blog */
        $blog = $persistenceManager->getObjectByIdentifier(1, Blog::class);
        $blog->setPid(2);
        $persistenceManager->update($blog);
        $persistenceManager->persistAll();
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/BackendTest/movingEntityMovesInlineChildrenAssertion.csv');
        $pids = [];
        foreach ($blog->getPosts() as $post) {
            $pids[$post->getTitle()] = $post->getPid();
        }
        ksort($pids);
        self::assertSame(['Post of moved blog' => 2, 'Second post of moved blog' => 2], $pids);
    }

    #[Test]
    public function movingEntityKeepsChildrenOfFieldWithMovingDisabled(): void
    {
        $GLOBALS['TCA']['tx_blogexample_domain_model_blog']['columns']['posts']['config']['behaviour']['disableMovingChildrenWithParent'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/movingEntityImport.csv');
        $persistenceManager = $this->get(PersistenceManager::class);
        /** @var Blog $blog */
        $blog = $persistenceManager->getObjectByIdentifier(1, Blog::class);
        $blog->setPid(2);
        $persistenceManager->update($blog);
        $persistenceManager->persistAll();
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/BackendTest/movingEntityKeepsChildrenOfFieldWithMovingDisabledAssertion.csv');
    }

    /**
     * The post model throws in `setPid()`: a new post inherits the pid of its blog and Extbase sets it by reflection.
     */
    #[Test]
    public function insertedEntityGetsPidWithoutCallingSetter(): void
    {
        // Given a blog on page 1 and a new post that is attached to it
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendTest/movingEntityImport.csv');
        $persistenceManager = $this->get(PersistenceManager::class);
        /** @var Blog $blog */
        $blog = $persistenceManager->getObjectByIdentifier(1, Blog::class);
        $post = new Post();
        $post->setTitle('New post');
        $blog->addPost($post);
        // When the blog is updated and persisted
        $persistenceManager->update($blog);
        $persistenceManager->persistAll();
        // Then the post knows the pid it was stored with
        self::assertSame(1, $post->getPid());
    }
}
