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
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Info;
use TYPO3Tests\BlogExample\Domain\Repository\PersonRepository;
use TYPO3Tests\BlogExample\Domain\Repository\PostRepository;

/**
 * Relations with a single child stored through foreign_field: the child record points to the
 * parent, the parent column holds the number of children. These tests cover what happens to the
 * former child when the relation is cleared or replaced.
 *
 * Every scenario is tested twice against the same result CSV in Fixtures/ToOneRelationRemoval/: once
 * with DataHandler as the reference (suffix "ByCore"), once with Extbase (suffix "ByExtbase").
 * The reload tests check Extbase only.
 *
 * Photo is a file relation without cascade, avatar a file relation with #[Cascade('remove')],
 * additional info an inline relation without cascade. Jane (person 1) and post 1 own a child,
 * John (person 2) and post 2 own none.
 */
final class ToOneRelationRemovalTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    /**
     * Jane's photo is cleared. Even without cascade the former reference 5 is deleted, like in the
     * backend, while it keeps pointing to Jane, and Jane's photo column becomes 0.
     *
     * @see clearingPhotoDeletesFormerReferenceByExtbase()
     */
    #[Test]
    public function clearingPhotoDeletesFormerReferenceByCore(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportPhoto.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                1 => ['photo' => ''],
            ],
        ];
        $cmdmap = [
            'sys_file_reference' => [
                5 => ['delete' => 1],
            ],
        ];

        // When: the photo is cleared for Jane and the former reference is deleted.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: Jane's photo column is 0 and reference 5 is flagged as deleted, still pointing to Jane.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/PhotoCleared.csv');
    }

    /**
     * Jane's photo is cleared. Even without cascade the former reference 5 is deleted, like in the
     * backend, while it keeps pointing to Jane, and Jane's photo column becomes 0.
     *
     * @see clearingPhotoDeletesFormerReferenceByCore()
     */
    #[Test]
    public function clearingPhotoDeletesFormerReferenceByExtbase(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportPhoto.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);

        // When: the photo is set to null and Jane is persisted.
        $jane->setPhoto(null);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: Jane's photo column is 0 and reference 5 is flagged as deleted, still pointing to Jane.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/PhotoCleared.csv');
    }

    /**
     * Jane's photo is replaced by a new reference. Even without cascade the former reference 5 is
     * deleted, like in the backend, the new reference 6 belongs to Jane and Jane's photo column
     * is 1.
     *
     * @see replacingPhotoDeletesFormerReferenceByExtbase()
     */
    #[Test]
    public function replacingPhotoDeletesFormerReferenceByCore(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportPhoto.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'sys_file_reference' => [
                'NEW1' => ['pid' => 0, 'uid_local' => 1],
            ],
            'tx_blogexample_domain_model_person' => [
                1 => ['photo' => 'NEW1'],
            ],
        ];
        $cmdmap = [
            'sys_file_reference' => [
                5 => ['delete' => 1],
            ],
        ];

        // When: the datamap creates reference 6 for Jane and the cmdmap deletes reference 5.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: Jane's photo column is 1, reference 6 belongs to Jane and reference 5 is flagged as deleted.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/PhotoReplaced.csv');
    }

    /**
     * Jane's photo is replaced by a new reference. Even without cascade the former reference 5 is
     * deleted, like in the backend, the new reference 6 belongs to Jane and Jane's photo column
     * is 1.
     *
     * @see replacingPhotoDeletesFormerReferenceByCore()
     */
    #[Test]
    public function replacingPhotoDeletesFormerReferenceByExtbase(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportPhoto.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);

        // When: the photo is replaced by a new file reference and Jane is persisted.
        $fileReference = new FileReference();
        $this->get(ReflectionService::class)->setRawEntityPropertyValue($fileReference, 'uidLocal', 1);
        $jane->setPhoto($fileReference);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: Jane's photo column is 1, reference 6 belongs to Jane and reference 5 is flagged as deleted.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/PhotoReplaced.csv');
    }

    /**
     * Jane's avatar is cleared. The #[Cascade('remove')] annotation makes no difference: the former
     * reference 5 is deleted as without cascade, while it keeps pointing to Jane, and Jane's
     * avatar column becomes 0.
     *
     * @see clearingAvatarDeletesFormerReferenceByExtbase()
     */
    #[Test]
    public function clearingAvatarDeletesFormerReferenceByCore(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportAvatar.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                1 => ['avatar' => ''],
            ],
        ];
        $cmdmap = [
            'sys_file_reference' => [
                5 => ['delete' => 1],
            ],
        ];

        // When: the avatar is cleared for Jane and the former reference is deleted.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: Jane's avatar column is 0 and reference 5 is flagged as deleted, still pointing to Jane.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/AvatarCleared.csv');
    }

    /**
     * Jane's avatar is cleared. The #[Cascade('remove')] annotation makes no difference: the former
     * reference 5 is deleted as without cascade, while it keeps pointing to Jane, and Jane's
     * avatar column becomes 0.
     *
     * @see clearingAvatarDeletesFormerReferenceByCore()
     */
    #[Test]
    public function clearingAvatarDeletesFormerReferenceByExtbase(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportAvatar.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);

        // When: the avatar is set to null and Jane is persisted.
        $jane->setAvatar(null);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: Jane's avatar column is 0 and reference 5 is flagged as deleted, still pointing to Jane.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/AvatarCleared.csv');
    }

    /**
     * The additional info of post 1 is cleared. Even without cascade the former info 1 is deleted,
     * like in the backend, while it keeps pointing to post 1, and the additional_info column of
     * post 1 becomes 0.
     *
     * @see clearingAdditionalInfoDeletesFormerInfoByExtbase()
     */
    #[Test]
    public function clearingAdditionalInfoDeletesFormerInfoByCore(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportInfo.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_post' => [
                1 => ['additional_info' => ''],
            ],
        ];
        $cmdmap = [
            'tx_blogexample_domain_model_info' => [
                1 => ['delete' => 1],
            ],
        ];

        // When: the datamap clears the additional info of post 1 and the cmdmap deletes info 1.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: The additional_info column of post 1 is 0 and info 1 is flagged as deleted, still pointing to post 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/InfoCleared.csv');
    }

    /**
     * The additional info of post 1 is cleared. Even without cascade the former info 1 is deleted,
     * like in the backend, while it keeps pointing to post 1, and the additional_info column of
     * post 1 becomes 0.
     *
     * @see clearingAdditionalInfoDeletesFormerInfoByCore()
     */
    #[Test]
    public function clearingAdditionalInfoDeletesFormerInfoByExtbase(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportInfo.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $postRepository = $this->get(PostRepository::class);
        $post = $postRepository->findByUid(1);

        // When: the additional info is set to null and post 1 is persisted.
        $post->setAdditionalInfo(null);
        $postRepository->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: The additional_info column of post 1 is 0 and info 1 is flagged as deleted, still pointing to post 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/InfoCleared.csv');
    }

    /**
     * The additional info of post 1 is replaced by a new info. Even without cascade the former
     * info 1 is deleted, like in the backend, the new info 2 belongs to post 1 and the
     * additional_info column of post 1 is 1.
     *
     * @see replacingAdditionalInfoDeletesFormerInfoByExtbase()
     */
    #[Test]
    public function replacingAdditionalInfoDeletesFormerInfoByCore(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportInfo.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_info' => [
                'NEW1' => ['pid' => 1, 'name' => 'New info'],
            ],
            'tx_blogexample_domain_model_post' => [
                1 => ['additional_info' => 'NEW1'],
            ],
        ];
        $cmdmap = [
            'tx_blogexample_domain_model_info' => [
                1 => ['delete' => 1],
            ],
        ];

        // When: the datamap creates info 2 for post 1 and the cmdmap deletes info 1.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: The additional_info column of post 1 is 1, info 2 belongs to post 1 and info 1 is flagged as deleted.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/InfoReplaced.csv');
    }

    /**
     * The additional info of post 1 is replaced by a new info. Even without cascade the former
     * info 1 is deleted, like in the backend, the new info 2 belongs to post 1 and the
     * additional_info column of post 1 is 1.
     *
     * @see replacingAdditionalInfoDeletesFormerInfoByCore()
     */
    #[Test]
    public function replacingAdditionalInfoDeletesFormerInfoByExtbase(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportInfo.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $postRepository = $this->get(PostRepository::class);
        $post = $postRepository->findByUid(1);

        // When: the additional info is replaced by a new info and post 1 is persisted.
        $info = new Info();
        $info->setPid(1);
        $info->setName('New info');
        $post->setAdditionalInfo($info);
        $postRepository->update($post);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: The additional_info column of post 1 is 1, info 2 belongs to post 1 and info 1 is flagged as deleted.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/InfoReplaced.csv');
    }

    /**
     * Jane's photo is set to null, persisted and Jane is loaded again. The reloaded Jane has no
     * photo.
     */
    #[Test]
    public function clearedPhotoStaysClearedAfterReloadByExtbase(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportPhoto.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);

        // When: the photo is set to null, Jane is persisted and loaded again from the database.
        $jane->setPhoto(null);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();
        $this->get(PersistenceManager::class)->clearState();
        $reloadedJane = $personRepository->findByUid(1);

        // Then: the reloaded Jane has no photo.
        self::assertNull($reloadedJane->getPhoto());
    }

    /**
     * The additional info of post 1 is set to null, persisted and post 1 is loaded again. The
     * reloaded post 1 has no additional info.
     */
    #[Test]
    public function clearedAdditionalInfoStaysClearedAfterReloadByExtbase(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationRemoval/ImportInfo.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $postRepository = $this->get(PostRepository::class);
        $post = $postRepository->findByUid(1);

        // When: the additional info is set to null, post 1 is persisted and loaded again from the database.
        $post->setAdditionalInfo(null);
        $postRepository->update($post);
        $this->get(PersistenceManager::class)->persistAll();
        $this->get(PersistenceManager::class)->clearState();
        $reloadedPost = $postRepository->findByUid(1);

        // Then: the reloaded post 1 has no additional info.
        self::assertNull($reloadedPost->getAdditionalInfo());
    }
}
