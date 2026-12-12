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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Blog;
use TYPO3Tests\BlogExample\Domain\Repository\BlogRepository;
use TYPO3Tests\BlogExample\Domain\Repository\BookmarkRepository;
use TYPO3Tests\BlogExample\Domain\Repository\PostRepository;

final class WorkspaceTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    private BlogRepository $blogRepository;

    private PostRepository $postRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspaceTestImport.csv');
    }

    /**
     * Minimal frontend environment to satisfy Extbase Typo3DbBackend
     */
    private function setupSubjectInFrontend(int $workspaceId = 1): void
    {
        $context = new Context();
        $context->setAspect('workspace', new WorkspaceAspect($workspaceId));
        GeneralUtility::setSingletonInstance(Context::class, $context);
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([]);
        $request = (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('frontend.typoscript', $frontendTypoScript);
        $this->blogRepository = $this->get(BlogRepository::class);
        $this->postRepository = $this->get(PostRepository::class);
        // ConfigurationManager is used by PersistenceManager to retrieve configuration.
        // We set a proper extensionName and pluginName for the ConfigurationManager singleton
        // here, to not run into warnings due to incomplete test setup.
        $configurationManager = $this->get(ConfigurationManager::class);
        $configurationManager->setConfiguration([
            'extensionName' => 'blog_example',
            'pluginName' => 'test',
        ]);
        $configurationManager->setRequest($request);
    }

    /**
     * Minimal backend user configuration to satisfy Extbase Typo3DbBackend
     */
    private function setupSubjectInBackend(int $workspaceId = 1): void
    {
        $backendUser = new BackendUserAuthentication();
        $backendUser->workspace = $workspaceId;
        $GLOBALS['BE_USER'] = $backendUser;
        $context = new Context();
        $context->setAspect('backend.user', new UserAspect($backendUser));
        $context->setAspect('workspace', new WorkspaceAspect($workspaceId));
        GeneralUtility::setSingletonInstance(Context::class, $context);
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([]);
        $request = (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('frontend.typoscript', $frontendTypoScript);
        $this->blogRepository = $this->get(BlogRepository::class);
        // ConfigurationManager is used by PersistenceManager to retrieve configuration.
        // We set a proper extensionName and pluginName for the ConfigurationManager singleton
        // here, to not run into warnings due to incomplete test setup.
        $configurationManager = $this->get(ConfigurationManager::class);
        $configurationManager->setConfiguration([
            'extensionName' => 'blog_example',
            'pluginName' => 'test',
        ]);
        $configurationManager->setRequest($request);
    }

    public static function contextDataProvider(): array
    {
        return [
            'test frontend context' => [
                'context' => 'FE',
            ],
            'test backend context' => [
                'context' => 'BE',
            ],
        ];
    }

    #[DataProvider('contextDataProvider')]
    #[Test]
    public function countReturnsCorrectNumberOfBlogs(string $context): void
    {
        if ($context === 'FE') {
            $this->setupSubjectInFrontend();
        } else {
            $this->setupSubjectInBackend();
        }

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        // In workspace all records need to be fetched, thus enableFields is ignored
        // This means we select even hidden (but not deleted) records for count()
        self::assertCount(6, $query->execute());
    }

    #[DataProvider('contextDataProvider')]
    #[Test]
    public function fetchingHiddenBlogInWorkspace(string $context): void
    {
        // Set up Context for Workspace=1
        if ($context === 'FE') {
            $this->setupSubjectInFrontend();
        } else {
            $this->setupSubjectInBackend();
        }

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setStoragePageIds([0]);
        $query->matching(
            $query->logicalOr(
                $query->like('title', '%Blog2%'),
                $query->like('title', '%Blog4%'),
                $query->like('title', '%Blog6%')
            )
        );
        $query->setOrderings(['title' => QueryInterface::ORDER_ASCENDING]);

        // Respect hidden flags, only show the item that was hidden in live, but is now visible in workspace
        $querySettings->setIgnoreEnableFields(false);
        $items = $query->execute();
        $foundItems = [];
        foreach ($items as $item) {
            $foundItems[] = $item->getTitle();
        }
        self::assertEquals(['WorkspaceOverlay Blog6Enabled'], $foundItems);

        // Allow hidden records to show up (resulting in 3 blog items)
        $querySettings->setIgnoreEnableFields(true);
        $items = $query->execute();
        $foundItems = [];
        foreach ($items as $item) {
            $foundItems[] = $item->getTitle();
        }
        self::assertEquals([
            'WorkspaceOverlay Blog2HiddenInWorkspace',
            'WorkspaceOverlay Blog4HiddenInLiveAndWorkspace',
            'WorkspaceOverlay Blog6Enabled',
        ], $foundItems);
    }

    #[DataProvider('contextDataProvider')]
    #[Test]
    public function fetchingAllBlogsReturnsCorrectNumberOfBlogs(string $context): void
    {
        if ($context === 'FE') {
            $this->setupSubjectInFrontend();
        } else {
            $this->setupSubjectInBackend();
        }

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $query->setOrderings(['uid' => QueryInterface::ORDER_ASCENDING]);
        $blogs = $query->execute()->toArray();
        self::assertCount(4, $blogs);
        // Check first blog was overlaid with workspace preview
        $firstBlog = array_shift($blogs);
        self::assertSame(1, $firstBlog->getUid());
        self::assertSame('WorkspaceOverlay Blog1', $firstBlog->getTitle());
        // Check second-last blog was enabled in workspace preview
        array_pop($blogs);
        $lastBlog = array_pop($blogs);
        self::assertSame(6, $lastBlog->getUid());
        self::assertSame('WorkspaceOverlay Blog6Enabled', $lastBlog->getTitle());
    }

    #[DataProvider('contextDataProvider')]
    #[Test]
    public function fetchingBlogReturnsOverlaidWorkspaceVersionForRelations(string $context): void
    {
        if ($context === 'FE') {
            $this->setupSubjectInFrontend();
        } else {
            $this->setupSubjectInBackend();
        }

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setStoragePageIds([0]);
        $query->matching($query->equals('uid', 1));
        $blog = $query->execute()->getFirst();
        $posts = $blog->getPosts()->toArray();
        self::assertSame('WorkspaceOverlay Blog1', $blog->getTitle());
        self::assertCount(10, (array)$posts);
        self::assertSame('WorkspaceOverlay Post1', $posts[0]->getTitle());
        self::assertSame('WorkspaceOverlay Post2', $posts[1]->getTitle());
        self::assertSame('WorkspaceOverlay Post3', $posts[2]->getTitle());
    }

    public static function sortingOfRelationsDataProvider(): array
    {
        return [
            'frontend, live workspace' => ['FE', 0, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]],
            'frontend, workspace' => ['FE', 1, [3, 1, 2, 4, 5, 6, 7, 8, 9, 10]],
            'backend, live workspace' => ['BE', 0, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]],
            'backend, workspace' => ['BE', 1, [3, 1, 2, 4, 5, 6, 7, 8, 9, 10]],
        ];
    }

    #[DataProvider('sortingOfRelationsDataProvider')]
    #[Test]
    public function fetchingBlogReturnsRelationsInSortingOfWorkspace(
        string $context,
        int $workspaceId,
        array $expectedUids,
    ): void {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_blogexample_domain_model_post');

        foreach ([101 => 2, 102 => 3, 103 => 1] as $versionUid => $sorting) {
            $connection->update(
                'tx_blogexample_domain_model_post',
                ['sorting' => $sorting],
                ['uid' => $versionUid],
            );
        }

        if ($context === 'FE') {
            $this->setupSubjectInFrontend($workspaceId);
        } else {
            $this->setupSubjectInBackend($workspaceId);
        }

        $blog = $this->blogRepository->findByUid(1);
        $uids = [];

        foreach ($blog->getPosts() as $post) {
            $uids[] = $post->getUid();
        }

        self::assertSame($expectedUids, $uids);
    }

    public static function sortingOfCommaSeparatedRelationsDataProvider(): array
    {
        return [
            'frontend, live workspace' => ['FE', 0, [3, 1, 2]],
            'frontend, workspace' => ['FE', 1, [2, 3, 1]],
            'backend, live workspace' => ['BE', 0, [3, 1, 2]],
            'backend, workspace' => ['BE', 1, [2, 3, 1]],
        ];
    }

    #[DataProvider('sortingOfCommaSeparatedRelationsDataProvider')]
    #[Test]
    public function fetchingBlogReturnsCommaSeparatedRelationsInOrderOfFieldValue(
        string $context,
        int $workspaceId,
        array $expectedUids,
    ): void {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_blogexample_domain_model_blog');
        $connection->update('tx_blogexample_domain_model_blog', ['pinned_posts' => '3,1,2'], ['uid' => 1]);
        $connection->update('tx_blogexample_domain_model_blog', ['pinned_posts' => '2,3,1'], ['uid' => 101]);

        if ($context === 'FE') {
            $this->setupSubjectInFrontend($workspaceId);
        } else {
            $this->setupSubjectInBackend($workspaceId);
        }

        $uids = [];
        foreach ($this->blogRepository->findByUid(1)->getPinnedPosts() as $post) {
            $uids[] = $post->getUid();
        }

        self::assertSame($expectedUids, $uids);
    }

    public static function sortingOfRelationsByTableSortingDataProvider(): array
    {
        return [
            'frontend, live workspace' => ['FE', 0, [2, 3, 1]],
            'frontend, workspace' => ['FE', 1, [3, 1, 2]],
            'backend, live workspace' => ['BE', 0, [2, 3, 1]],
            'backend, workspace' => ['BE', 1, [3, 1, 2]],
        ];
    }

    #[DataProvider('sortingOfRelationsByTableSortingDataProvider')]
    #[Test]
    public function fetchingBookmarkReturnsRelationsWithoutForeignSortbyInSortingOfChildTable(
        string $context,
        int $workspaceId,
        array $expectedUids,
    ): void {
        $this->getConnectionPool()->getConnectionForTable('tx_blogexample_domain_model_bookmark')
            ->insert('tx_blogexample_domain_model_bookmark', ['uid' => 1, 'title' => 'Bookmark1', 'posts' => 3]);
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_blogexample_domain_model_post');
        foreach ([1 => 3, 2 => 1, 3 => 2, 101 => 2, 102 => 3, 103 => 1] as $uid => $sorting) {
            $connection->update(
                'tx_blogexample_domain_model_post',
                ['bookmark' => 1, 'sorting' => $sorting],
                ['uid' => $uid],
            );
        }

        if ($context === 'FE') {
            $this->setupSubjectInFrontend($workspaceId);
        } else {
            $this->setupSubjectInBackend($workspaceId);
        }

        $uids = [];
        foreach ($this->get(BookmarkRepository::class)->findByUid(1)->getPosts() as $post) {
            $uids[] = $post->getUid();
        }

        self::assertSame($expectedUids, $uids);
    }

    #[Test]
    public function fetchingPostKeepsRelationsSortedByLiveUidInWorkspace(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_blogexample_domain_model_comment');

        $connection->insert(
            'tx_blogexample_domain_model_comment',
            [
                'uid' => 1,
                'post' => 1,
                'content' => 'Comment1',
                'date' => '2025-01-01 12:00:00',
            ],
        );
        $connection->insert(
            'tx_blogexample_domain_model_comment',
            [
                'uid' => 2,
                'post' => 1,
                'content' => 'Comment2',
                'date' => '2025-01-01 12:00:00',
            ],
        );
        $connection->insert(
            'tx_blogexample_domain_model_comment',
            [
                'uid' => 101,
                'post' => 1,
                'content' => 'WorkspaceOverlay Comment1',
                'date' => '2025-01-01 12:00:00',
                't3ver_oid' => 1,
                't3ver_wsid' => 1,
            ],
        );
        $connection->update(
            'tx_blogexample_domain_model_post',
            ['comments' => 2],
            ['uid' => 1],
        );
        $connection->update(
            'tx_blogexample_domain_model_post',
            ['comments' => 2],
            ['uid' => 101],
        );

        $this->setupSubjectInFrontend();

        $contents = [];
        foreach ($this->postRepository->findByUid(1)->getComments() as $comment) {
            $contents[] = $comment->getContent();
        }

        // "foreign_default_sortby" is "uid desc": The uid of the version must not affect the order
        self::assertSame(['Comment2', 'WorkspaceOverlay Comment1'], $contents);
    }

    #[Test]
    public function fetchingBlogReturnsManyToManyRelationsInLiveWorkspace(): void
    {
        // Simulate LIVE workspace -> 3 relations
        $this->setupSubjectInFrontend(0);
        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $query->matching($query->equals('uid', 1));
        /** @var Blog $blog */
        $blog = $query->execute()->getFirst();
        self::assertEquals('Blog1', $blog->getTitle());
        self::assertCount(3, $blog->getCategories());
    }

    #[Test]
    public function fetchingBlogReturnsOverlaidWorkspaceVersionForManyToManyRelations(): void
    {
        $this->setupSubjectInFrontend();
        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $query->matching($query->equals('uid', 1));
        /** @var Blog $blog */
        $blog = $query->execute()->getFirst();
        self::assertEquals('WorkspaceOverlay Blog1', $blog->getTitle());
        self::assertCount(2, $blog->getCategories());
    }

    public static function recordNewInWorkspaceDataProvider(): array
    {
        return [
            'frontend, live workspace' => ['FE', 0, false, false],
            'frontend, live workspace, ignoring enable fields' => ['FE', 0, true, false],
            'frontend, same workspace' => ['FE', 1, false, true],
            'frontend, other workspace' => ['FE', 2, false, false],
            'frontend, other workspace, ignoring enable fields' => ['FE', 2, true, false],
            'backend, live workspace' => ['BE', 0, false, false],
            'backend, live workspace, ignoring enable fields' => ['BE', 0, true, false],
            'backend, same workspace' => ['BE', 1, false, true],
            'backend, other workspace' => ['BE', 2, false, false],
            'backend, other workspace, ignoring enable fields' => ['BE', 2, true, false],
        ];
    }

    #[DataProvider('recordNewInWorkspaceDataProvider')]
    #[Test]
    public function recordNewInWorkspaceIsOnlyReturnedInThatWorkspace(string $context, int $workspaceId, bool $ignoreEnableFields, bool $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspaceNewRecordImport.csv');
        if ($context === 'FE') {
            $this->setupSubjectInFrontend($workspaceId);
            $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        } else {
            $this->setupSubjectInBackend($workspaceId);
            $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        }
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $querySettings->setIgnoreEnableFields($ignoreEnableFields);
        $query->matching($query->equals('uid', 105));
        $titles = [];
        foreach ($query->execute()->toArray() as $blog) {
            $titles[] = $blog->getTitle();
        }
        self::assertSame($expected ? ['Blog new in workspace 1'] : [], $titles);
        self::assertSame(count($titles), $query->count());
    }

    public static function translationNewInOtherWorkspaceDataProvider(): array
    {
        return [
            'live workspace' => [0],
            'other workspace' => [2],
        ];
    }

    #[DataProvider('translationNewInOtherWorkspaceDataProvider')]
    #[Test]
    public function defaultRecordIsReturnedWithOverlaysMixedIfItsTranslationIsNewInOtherWorkspace(int $workspaceId): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspaceNewRecordImport.csv');
        $this->setupSubjectInBackend($workspaceId);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $querySettings->setLanguageAspect(new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_MIXED));
        $titles = [];
        foreach ($query->execute()->toArray() as $blog) {
            $titles[] = $blog->getTitle();
        }
        self::assertContains('Blog with translation new in workspace 1', $titles);
        self::assertNotContains('Blog translated in workspace 1', $titles);
    }

    public static function relationConstraintOnWorkspaceRecordsDataProvider(): array
    {
        return [
            'child new in workspace 2, live workspace' => [0, 'Post new in workspace 2', []],
            'child new in workspace 2, workspace 1' => [1, 'Post new in workspace 2', []],
            'child new in workspace 2, workspace 2' => [2, 'Post new in workspace 2', ['Blog1']],
            'child changed in workspace 1, live workspace' => [0, 'WorkspaceOverlay Post2', []],
            'child changed in workspace 1, workspace 1' => [1, 'WorkspaceOverlay Post2', ['WorkspaceOverlay Blog1']],
            'child changed in workspace 1, workspace 2' => [2, 'WorkspaceOverlay Post2', []],
        ];
    }

    #[DataProvider('relationConstraintOnWorkspaceRecordsDataProvider')]
    #[Test]
    public function relationConstraintOnlyMatchesChildrenOfLiveAndCurrentWorkspace(int $workspaceId, string $postTitle, array $expectedTitles): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspaceNewRecordImport.csv');
        $this->setupSubjectInBackend($workspaceId);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));

        $query = $this->blogRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $query->matching($query->equals('posts.title', $postTitle));
        $titles = [];
        foreach ($query->execute()->toArray() as $blog) {
            $titles[] = $blog->getTitle();
        }
        self::assertSame($expectedTitles, $titles);
        self::assertSame(count($expectedTitles), $query->count());
    }

    #[Test]
    public function limitConstraintReturnsRelevantPosts(): void
    {
        $this->setupSubjectInFrontend();
        $query = $this->postRepository->createQuery();
        $querySettings = $query->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $query->setOrderings(['uid' => QueryInterface::ORDER_DESCENDING]);
        // Ensure the limit is applied after the overlay of draft records
        $query->setLimit(3);
        $posts = $query->execute()->toArray();
        self::assertCount(3, $posts);
    }
}
