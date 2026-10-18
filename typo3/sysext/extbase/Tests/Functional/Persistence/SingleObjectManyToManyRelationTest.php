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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Post;
use TYPO3Tests\BlogExample\Domain\Model\Tag;
use TYPO3Tests\BlogExample\Domain\Repository\PostRepository;

/**
 * Writes an MM field that holds a single related record: the field main_tag of a post.
 *
 * The field main_tag is a select with a foreign table, an MM table and maxitems 1. The domain model
 * Post maps it to the single object property $mainTag instead of an object storage. Post 1 is on the
 * storage page 2, tags 1 and 2 exist.
 *
 * Each scenario runs twice against the same result CSV: once through DataHandler (suffix "ByCore"),
 * which defines the expected result, and once through Extbase (suffix "ByExtbase").
 */
final class SingleObjectManyToManyRelationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/Base.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $GLOBALS['EXEC_TIME'] = 1700000000;
        $this->get(ConfigurationManager::class)->setConfiguration([
            'persistence' => ['storagePid' => 2],
            'extensionName' => 'blog_example',
            'pluginName' => 'test',
        ]);
        $this->get(ConfigurationManagerInterface::class)->setRequest(
            (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
        );
    }

    /**
     * Post 1 has no main tag, tag 2 becomes its main tag. DataHandler writes an MM row for tag 2
     * and the number of relations, 1, into the field main_tag.
     */
    #[Test]
    public function settingTheMainTagByCore(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithoutMainTag.csv');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_blogexample_domain_model_post' => [1 => ['main_tag' => '2']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/SetMainTag.csv');
    }

    /**
     * @see settingTheMainTagByCore()
     */
    #[Test]
    public function settingTheMainTagByExtbase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithoutMainTag.csv');
        $post = $this->get(PostRepository::class)->findByUid(1);
        $tag = $this->get(PersistenceManager::class)->getObjectByIdentifier(2, Tag::class);

        $post->setMainTag($tag);
        $this->get(PostRepository::class)->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/SetMainTag.csv');
    }

    /**
     * Post 1 has no main tag, a new tag becomes its main tag. DataHandler creates tag 3, writes an MM
     * row for it and writes 1 into the field main_tag.
     */
    #[Test]
    public function settingANewMainTagByCore(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithoutMainTag.csv');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tx_blogexample_domain_model_tag' => ['NEW1' => ['pid' => 2, 'name' => 'Brand new']],
            'tx_blogexample_domain_model_post' => [1 => ['main_tag' => 'NEW1']],
        ], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/SetNewMainTag.csv');
    }

    /**
     * @see settingANewMainTagByCore()
     */
    #[Test]
    public function settingANewMainTagByExtbase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithoutMainTag.csv');
        $post = $this->get(PostRepository::class)->findByUid(1);

        $post->setMainTag(new Tag('Brand new'));
        $this->get(PostRepository::class)->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/SetNewMainTag.csv');
    }

    /**
     * Post 1 has tag 1 as main tag, the backend form clears it with an empty string. DataHandler
     * deletes the MM row of tag 1 and writes 0 into the field main_tag.
     */
    #[Test]
    public function clearingTheMainTagByCore(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_blogexample_domain_model_post' => [1 => ['main_tag' => '']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ClearedMainTag.csv');
    }

    /**
     * @see clearingTheMainTagByCore()
     */
    #[Test]
    public function clearingTheMainTagByExtbase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');
        $post = $this->get(PostRepository::class)->findByUid(1);

        $post->setMainTag(null);
        $this->get(PostRepository::class)->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ClearedMainTag.csv');
    }

    /**
     * Post 1 has tag 1 as main tag, tag 2 replaces it. DataHandler replaces the MM row of tag 1 by
     * one for tag 2 and writes 1 into the field main_tag.
     */
    #[Test]
    public function replacingTheMainTagByCore(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_blogexample_domain_model_post' => [1 => ['main_tag' => '2']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ReplacedMainTag.csv');
    }

    /**
     * Extbase reads the replaced main tag back through the MM table after the persistence session
     * is cleared.
     *
     * @see replacingTheMainTagByCore()
     */
    #[Test]
    public function replacingTheMainTagByExtbase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');
        $post = $this->get(PostRepository::class)->findByUid(1);
        $tag = $this->get(PersistenceManager::class)->getObjectByIdentifier(2, Tag::class);

        $post->setMainTag($tag);
        $this->get(PostRepository::class)->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ReplacedMainTag.csv');
        $this->get(PersistenceManager::class)->clearState();
        self::assertSame('PHP', $this->get(PostRepository::class)->findByUid(1)->getMainTag()?->getName());
    }

    /**
     * Post 1 has tag 1 as main tag, only its title changes. DataHandler leaves the MM row of tag 1
     * and the field main_tag as they are.
     */
    #[Test]
    public function changingTheTitleKeepsTheMainTagByCore(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_blogexample_domain_model_post' => [1 => ['title' => 'Changed title']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ChangedTitleWithMainTag.csv');
    }

    /**
     * @see changingTheTitleKeepsTheMainTagByCore()
     */
    #[Test]
    public function changingTheTitleKeepsTheMainTagByExtbase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/Given/WithMainTag.csv');
        $post = $this->get(PostRepository::class)->findByUid(1);

        $post->setTitle('Changed title');
        $this->get(PostRepository::class)->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/ChangedTitleWithMainTag.csv');
    }

    /**
     * A new post with tag 2 as main tag is created. DataHandler inserts the post on the storage page,
     * writes an MM row for tag 2 and writes 1 into the field main_tag.
     */
    #[Test]
    public function addingAPostWithAMainTagByCore(): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_blogexample_domain_model_post' => ['NEW1' => ['pid' => 2, 'title' => 'New post', 'main_tag' => '2']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/AddedPostWithMainTag.csv');
    }

    /**
     * @see addingAPostWithAMainTagByCore()
     */
    #[Test]
    public function addingAPostWithAMainTagByExtbase(): void
    {
        $tag = $this->get(PersistenceManager::class)->getObjectByIdentifier(2, Tag::class);

        $post = new Post();
        $post->setTitle('New post');
        $post->setMainTag($tag);
        $this->get(PostRepository::class)->add($post);
        $this->get(PersistenceManager::class)->persistAll();

        $this->assertCSVDataSet(__DIR__ . '/Fixtures/SingleObjectManyToManyRelation/AddedPostWithMainTag.csv');
    }
}
