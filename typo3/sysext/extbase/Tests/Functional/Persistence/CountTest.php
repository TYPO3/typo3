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

namespace TYPO3\CMS\Extbase\Tests\Functional\Persistence;

use Doctrine\DBAL\Platforms\MariaDBPlatform as DoctrineMariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform as DoctrineMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform as DoctrinePostgreSQLPlatform;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Query;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Repository\BlogRepository;
use TYPO3Tests\BlogExample\Domain\Repository\PersonRepository;
use TYPO3Tests\BlogExample\Domain\Repository\PostRepository;

final class CountTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    /**
     * number of all records
     */
    private int $numberOfRecordsInFixture = 14;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/CountTestImport.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
    }

    #[Test]
    public function simpleCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        self::assertSame($this->numberOfRecordsInFixture, $query->count());
    }

    #[Test]
    public function offsetCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->setLimit($this->numberOfRecordsInFixture + 1);
        $query->setOffset(6);
        self::assertSame($this->numberOfRecordsInFixture - 6, $query->count());
    }

    #[Test]
    public function exceedingOffsetCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->setLimit($this->numberOfRecordsInFixture + 1);
        $query->setOffset($this->numberOfRecordsInFixture + 5);
        self::assertSame(0, $query->count());
    }

    #[Test]
    public function limitCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->setLimit(4);
        self::assertSame(4, $query->count());
    }

    #[Test]
    public function limitAndOffsetCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query
            ->setOffset($this->numberOfRecordsInFixture - 3)
            ->setLimit(4);
        self::assertSame(3, $query->count());
    }

    #[Test]
    public function inConstraintCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->matching(
            $query->in('uid', [1, 2, 3])
        );
        self::assertSame(3, $query->count());
    }

    /**
     * Test if count works with subproperties in subselects.
     */
    #[Test]
    public function subpropertyJoinCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->matching(
            $query->equals('blog.title', 'Blog1')
        );
        self::assertSame(10, $query->count());
    }

    /**
     * Test if count works with subproperties in subselects that use the same table as the repository.
     */
    #[Test]
    public function subpropertyJoinSameTableCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->matching(
            $query->equals('relatedPosts.title', 'Post2')
        );
        self::assertSame(1, $query->count());
    }

    /**
     * Test if count works with subproperties in multiple left join.
     */
    #[Test]
    public function subpropertyInMultipleLeftJoinCountTest(): void
    {
        $query = $this->get(PostRepository::class)->createQuery();
        $query->matching(
            $query->logicalOr(
                $query->equals('tags.uid', 1),
                $query->equals('tags.uid', 2)
            )
        );
        // QueryResult is lazy, so we have to run valid method to initialize
        $result = $query->execute();
        $result->valid();
        self::assertCount(10, $result);
    }

    #[Test]
    public function queryWithAndConditionsToTheSameTableReturnExpectedCount(): void
    {
        $personRepository = $this->get(PersonRepository::class);
        $query = $personRepository->createQuery();
        $query->matching(
            $query->logicalAnd(
                $query->equals('tags.name', 'TagForAuthor1'),
                $query->equals('tagsSpecial.name', 'SpecialTagForAuthor1')
            )
        );
        self::assertSame(1, $query->count());
    }

    #[Test]
    public function queryWithOrConditionsToTheSameTableReturnExpectedCount(): void
    {
        $personRepository = $this->get(PersonRepository::class);
        $query = $personRepository->createQuery();
        $query->matching(
            $query->logicalOr(
                $query->equals('tags.name', 'TagForAuthor1'),
                $query->equals('tagsSpecial.name', 'SpecialTagForAuthor1')
            )
        );
        self::assertSame(4, $query->count());
    }

    /**
     * A query with a custom SQL statement that joins the blog table and filters
     * by the blog title returns only a subset of the post table. Counting it
     * before iterating must reflect the JOIN and WHERE, not the table total.
     */
    #[Test]
    public function countOfQueryWithJoinAndWhereStatementMatchesReturnedObjects(): void
    {
        // Given: a query with a custom SQL statement selecting the posts of Blog3 only
        $query = $this->get(PostRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement(
            'SELECT post.* FROM tx_blogexample_domain_model_post post'
            . ' LEFT JOIN tx_blogexample_domain_model_blog blog ON blog.uid = post.blog'
            . ' WHERE blog.title = \'Blog3\' AND post.deleted = 0 AND post.hidden = 0'
            . ' ORDER BY post.uid'
        );

        // When: count() is called before the result is iterated
        $count = $query->count();

        // Then: the count is the number of posts the statement returns, not the table total
        self::assertSame(3, $count);
        self::assertNotSame($this->numberOfRecordsInFixture, $count);
        $titles = [];
        foreach ($query->execute() as $post) {
            $titles[] = $post->getTitle();
        }
        self::assertSame(['post with tag', 'post with tagged author', 'post with tag and tagged author'], $titles);
    }

    /**
     * A query with a custom QueryBuilder statement grouping the blogs by their
     * posts returns one row per group, so the count must be the number of groups
     * and not the number of rows within the first group.
     */
    #[Test]
    public function countOfQueryBuilderStatementWithGroupByMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(3, $query->count());
        self::assertCount(3, $query->execute()->toArray());
    }

    #[Test]
    public function countOfQueryBuilderStatementWithGroupByAndHavingMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $queryBuilder->having(
            'COUNT(post.uid) > ' . $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)
        );
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(2, $query->count());
        self::assertCount(2, $query->execute()->toArray());
    }

    /**
     * A HAVING clause may refer to an alias of the SELECT part. PostgreSQL does
     * not support output column aliases in HAVING at all.
     */
    #[Test]
    public function countOfQueryBuilderStatementWithHavingOnSelectAliasMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        if ($queryBuilder->getConnection()->getDatabasePlatform() instanceof DoctrinePostgreSQLPlatform) {
            self::markTestSkipped('PostgreSQL does not support select aliases in HAVING clauses.');
        }
        $queryBuilder
            ->addSelectLiteral('COUNT(post.uid) AS ' . $queryBuilder->quoteIdentifier('number_of_posts'))
            ->having(
                $queryBuilder->expr()->gt('number_of_posts', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
            );
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(2, $query->count());
        self::assertCount(2, $query->execute()->toArray());
    }

    /**
     * SQLite and PostgreSQL reject a HAVING clause on a select alias in a query
     * without aggregation.
     */
    #[Test]
    public function countOfQueryBuilderStatementWithHavingAndWithoutGroupByMatchesReturnedRows(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder()->resetGroupBy();
        $platform = $queryBuilder->getConnection()->getDatabasePlatform();
        if (!$platform instanceof DoctrineMySQLPlatform && !$platform instanceof DoctrineMariaDBPlatform) {
            self::markTestSkipped('Only MySQL and MariaDB support HAVING on a select alias without aggregation.');
        }
        $queryBuilder
            ->addSelectLiteral($queryBuilder->quoteIdentifier('post.uid') . ' * 2 AS ' . $queryBuilder->quoteIdentifier('distance'))
            ->having(
                $queryBuilder->expr()->lte('distance', $queryBuilder->createNamedParameter(8, Connection::PARAM_INT))
            );
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(4, $query->count());
        self::assertCount(4, $query->execute(true));
    }

    #[Test]
    public function countOfQueryBuilderStatementWithGroupByOnSelectAliasMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $queryBuilder
            ->selectLiteral(
                'MIN(' . $queryBuilder->quoteIdentifier('blog.uid') . ') AS ' . $queryBuilder->quoteIdentifier('uid'),
                'MIN(' . $queryBuilder->quoteIdentifier('blog.pid') . ') AS ' . $queryBuilder->quoteIdentifier('pid'),
                'UPPER(' . $queryBuilder->quoteIdentifier('blog.title') . ') AS ' . $queryBuilder->quoteIdentifier('grouped_title')
            )
            ->groupBy('grouped_title')
            ->resetOrderBy();
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(3, $query->count());
        self::assertCount(3, $query->execute()->toArray());
    }

    #[Test]
    public function countOfQueryBuilderStatementWithHavingAndDuplicateColumnNamesMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $queryBuilder
            ->addSelect('post.pid')
            ->addGroupBy('post.pid')
            ->having(
                'COUNT(post.uid) > ' . $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)
            );
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(2, $query->count());
        self::assertCount(2, $query->execute()->toArray());
    }

    #[Test]
    public function countOfQueryBuilderStatementWithGroupByRespectsLimitAndOffsetOfStatement(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $queryBuilder->setMaxResults(1)->setFirstResult(1);
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(1, $query->count());
        self::assertCount(1, $query->execute()->toArray());
    }

    #[Test]
    public function countOfQueryBuilderStatementWithGroupByAndWithoutResultIsZero(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder();
        $queryBuilder->having(
            'COUNT(post.uid) > ' . $queryBuilder->createNamedParameter(1000, Connection::PARAM_INT)
        );
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(0, $query->count());
        self::assertCount(0, $query->execute()->toArray());
    }

    #[Test]
    public function countOfDistinctQueryBuilderStatementWithGroupByMatchesReturnedObjects(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder()->distinct();
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertSame(3, $query->count());
        self::assertCount(3, $query->execute()->toArray());
    }

    /**
     * All three groups have the same pid, so DISTINCT merges them into one row.
     */
    #[Test]
    public function countOfDistinctQueryBuilderStatementWithGroupByMatchesMergedRows(): void
    {
        $queryBuilder = $this->createBlogsWithPostsQueryBuilder()
            ->select('blog.pid')
            ->distinct()
            ->resetOrderBy();
        $query = $this->get(BlogRepository::class)->createQuery();
        self::assertInstanceOf(Query::class, $query);
        $query->statement($queryBuilder);

        self::assertCount(1, $queryBuilder->executeQuery()->fetchAllAssociative());
        self::assertSame(1, $query->count());
    }

    private function createBlogsWithPostsQueryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_blogexample_domain_model_blog');
        $queryBuilder
            ->select('blog.uid', 'blog.pid', 'blog.title')
            ->from('tx_blogexample_domain_model_blog', 'blog')
            ->join(
                'blog',
                'tx_blogexample_domain_model_post',
                'post',
                $queryBuilder->expr()->eq('post.blog', $queryBuilder->quoteIdentifier('blog.uid'))
            )
            ->groupBy('blog.uid', 'blog.pid', 'blog.title')
            ->orderBy('blog.uid');
        return $queryBuilder;
    }
}
