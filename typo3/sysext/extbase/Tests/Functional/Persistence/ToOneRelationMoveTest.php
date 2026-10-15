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
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Info;
use TYPO3Tests\BlogExample\Domain\Repository\PersonRepository;
use TYPO3Tests\BlogExample\Domain\Repository\PostRepository;

/**
 * Relations with a single child stored through foreign_field: the child record points to the
 * parent, the parent column holds the number of children. These tests cover handing an existing
 * child over to another parent, in both persist orders.
 *
 * Every scenario is tested twice against the same result CSV in Fixtures/ToOneRelationMove/: once
 * with DataHandler as the reference (suffix "ByCore"), once with Extbase (suffix "ByExtbase").
 *
 * Photo is a file relation without cascade, avatar a file relation with #[Cascade('remove')],
 * additional info an inline relation without cascade. Jane (person 1) and post 1 own a child,
 * John (person 2) and post 2 own none.
 */
final class ToOneRelationMoveTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    /**
     * Reference 5 of the photo is handed over from Jane to John, Jane first (datamap order for
     * DataHandler, order of the update calls for Extbase). The existing reference row moves to
     * John and keeps its title, the photo columns are 0 for Jane and 1 for John, and nothing is
     * deleted.
     *
     * @see movingPhotoFromJaneToJohnJaneFirstByExtbase()
     */
    #[Test]
    public function movingPhotoFromJaneToJohnJaneFirstByCore(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportPhoto.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                1 => ['photo' => ''],
                2 => ['photo' => '5'],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears Jane and assigns reference 5 to John, Jane first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the photo columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/PhotoMovedJaneFirst.csv');
    }

    /**
     * Reference 5 of the photo is handed over from Jane to John, Jane first (datamap order for
     * DataHandler, order of the update calls for Extbase). The existing reference row moves to
     * John and keeps its title, the photo columns are 0 for Jane and 1 for John, and nothing is
     * deleted.
     *
     * @see movingPhotoFromJaneToJohnJaneFirstByCore()
     */
    #[Test]
    public function movingPhotoFromJaneToJohnJaneFirstByExtbase(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportPhoto.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);
        $john = $personRepository->findByUid(2);

        // When: the reference is moved from Jane to John and both are updated, Jane first.
        $reference = $jane->getPhoto();
        $jane->setPhoto(null);
        $john->setPhoto($reference);
        $personRepository->update($jane);
        $personRepository->update($john);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the photo columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/PhotoMovedJaneFirst.csv');
    }

    /**
     * Reference 5 of the photo is handed over from Jane to John, John first (datamap order for
     * DataHandler, order of the update calls for Extbase). The existing reference row moves to
     * John and keeps its title, the photo columns are 0 for Jane and 1 for John, and nothing is
     * deleted.
     *
     * @see movingPhotoFromJaneToJohnJohnFirstByExtbase()
     */
    #[Test]
    public function movingPhotoFromJaneToJohnJohnFirstByCore(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportPhoto.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                2 => ['photo' => '5'],
                1 => ['photo' => ''],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears Jane and assigns reference 5 to John, John first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the photo columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/PhotoMovedJohnFirst.csv');
    }

    /**
     * Reference 5 of the photo is handed over from Jane to John, John first (datamap order for
     * DataHandler, order of the update calls for Extbase). The existing reference row moves to
     * John and keeps its title, the photo columns are 0 for Jane and 1 for John, and nothing is
     * deleted.
     *
     * @see movingPhotoFromJaneToJohnJohnFirstByCore()
     */
    #[Test]
    public function movingPhotoFromJaneToJohnJohnFirstByExtbase(): void
    {
        // Given: Jane owns the only photo reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportPhoto.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);
        $john = $personRepository->findByUid(2);

        // When: the reference is moved from Jane to John and both are updated, John first.
        $reference = $jane->getPhoto();
        $jane->setPhoto(null);
        $john->setPhoto($reference);
        $personRepository->update($john);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the photo columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/PhotoMovedJohnFirst.csv');
    }

    /**
     * Reference 5 of the avatar is handed over from Jane to John, Jane first (datamap order for
     * DataHandler, order of the update calls for Extbase). The #[Cascade('remove')] annotation
     * makes no difference: the existing reference row moves to John and keeps its title, the
     * avatar columns are 0 for Jane and 1 for John, and the moved row is not deleted.
     *
     * @see movingAvatarFromJaneToJohnJaneFirstByExtbase()
     */
    #[Test]
    public function movingAvatarFromJaneToJohnJaneFirstByCore(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportAvatar.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                1 => ['avatar' => ''],
                2 => ['avatar' => '5'],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears Jane and assigns reference 5 to John, Jane first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the avatar columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/AvatarMovedJaneFirst.csv');
    }

    /**
     * Reference 5 of the avatar is handed over from Jane to John, Jane first (datamap order for
     * DataHandler, order of the update calls for Extbase). The #[Cascade('remove')] annotation
     * makes no difference: the existing reference row moves to John and keeps its title, the
     * avatar columns are 0 for Jane and 1 for John, and the moved row is not deleted.
     *
     * @see movingAvatarFromJaneToJohnJaneFirstByCore()
     */
    #[Test]
    public function movingAvatarFromJaneToJohnJaneFirstByExtbase(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportAvatar.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);
        $john = $personRepository->findByUid(2);

        // When: the reference is moved from Jane to John and both are updated, Jane first.
        $reference = $jane->getAvatar();
        $jane->setAvatar(null);
        $john->setAvatar($reference);
        $personRepository->update($jane);
        $personRepository->update($john);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the avatar columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/AvatarMovedJaneFirst.csv');
    }

    /**
     * Reference 5 of the avatar is handed over from Jane to John, John first (datamap order for
     * DataHandler, order of the update calls for Extbase). The #[Cascade('remove')] annotation
     * makes no difference: the existing reference row moves to John and keeps its title, the
     * avatar columns are 0 for Jane and 1 for John, and the moved row is not deleted.
     *
     * @see movingAvatarFromJaneToJohnJohnFirstByExtbase()
     */
    #[Test]
    public function movingAvatarFromJaneToJohnJohnFirstByCore(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportAvatar.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_person' => [
                2 => ['avatar' => '5'],
                1 => ['avatar' => ''],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears Jane and assigns reference 5 to John, John first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the avatar columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/AvatarMovedJohnFirst.csv');
    }

    /**
     * Reference 5 of the avatar is handed over from Jane to John, John first (datamap order for
     * DataHandler, order of the update calls for Extbase). The #[Cascade('remove')] annotation
     * makes no difference: the existing reference row moves to John and keeps its title, the
     * avatar columns are 0 for Jane and 1 for John, and the moved row is not deleted.
     *
     * @see movingAvatarFromJaneToJohnJohnFirstByCore()
     */
    #[Test]
    public function movingAvatarFromJaneToJohnJohnFirstByExtbase(): void
    {
        // Given: Jane owns the only avatar reference 5, John owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportAvatar.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $personRepository = $this->get(PersonRepository::class);
        $jane = $personRepository->findByUid(1);
        $john = $personRepository->findByUid(2);

        // When: the reference is moved from Jane to John and both are updated, John first.
        $reference = $jane->getAvatar();
        $jane->setAvatar(null);
        $john->setAvatar($reference);
        $personRepository->update($john);
        $personRepository->update($jane);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: reference 5 belongs to John with its title kept, is not deleted, and the avatar columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/AvatarMovedJohnFirst.csv');
    }

    /**
     * Info 1 is handed over from post 1 to post 2, post 1 first (datamap order for DataHandler,
     * order of the update calls for Extbase). The existing info row moves to post 2 and keeps its
     * name, the additional_info columns are 0 for post 1 and 1 for post 2, and nothing is deleted.
     *
     * @see movingAdditionalInfoFromPost1ToPost2Post1FirstByExtbase()
     */
    #[Test]
    public function movingAdditionalInfoFromPost1ToPost2Post1FirstByCore(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportInfo.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_post' => [
                1 => ['additional_info' => ''],
                2 => ['additional_info' => '1'],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears post 1 and assigns info 1 to post 2, post 1 first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: info 1 belongs to post 2 with its name kept, is not deleted, and the additional_info columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/InfoMovedPost1First.csv');
    }

    /**
     * Info 1 is handed over from post 1 to post 2, post 1 first (datamap order for DataHandler,
     * order of the update calls for Extbase). The existing info row moves to post 2 and keeps its
     * name, the additional_info columns are 0 for post 1 and 1 for post 2, and nothing is deleted.
     *
     * @see movingAdditionalInfoFromPost1ToPost2Post1FirstByCore()
     */
    #[Test]
    public function movingAdditionalInfoFromPost1ToPost2Post1FirstByExtbase(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportInfo.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $postRepository = $this->get(PostRepository::class);
        $post1 = $postRepository->findByUid(1);
        $post2 = $postRepository->findByUid(2);

        // When: the info is moved from post 1 to post 2 and both are updated, post 1 first.
        $info = $post1->getAdditionalInfo();
        $post1->setAdditionalInfo(null);
        $post2->setAdditionalInfo($info);
        $postRepository->update($post1);
        $postRepository->update($post2);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: info 1 belongs to post 2 with its name kept, is not deleted, and the additional_info columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/InfoMovedPost1First.csv');
    }

    /**
     * Info 1 is handed over from post 1 to post 2, post 2 first (datamap order for DataHandler,
     * order of the update calls for Extbase). The existing info row moves to post 2 and keeps its
     * name, the additional_info columns are 0 for post 1 and 1 for post 2, and nothing is deleted.
     *
     * @see movingAdditionalInfoFromPost1ToPost2Post2FirstByExtbase()
     */
    #[Test]
    public function movingAdditionalInfoFromPost1ToPost2Post2FirstByCore(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none and an admin is logged in.
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportInfo.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $datamap = [
            'tx_blogexample_domain_model_post' => [
                2 => ['additional_info' => '1'],
                1 => ['additional_info' => ''],
            ],
        ];
        $cmdmap = [];

        // When: the datamap clears post 1 and assigns info 1 to post 2, post 2 first.
        $dataHandler->start($datamap, $cmdmap, $backendUser);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        // Then: info 1 belongs to post 2 with its name kept, is not deleted, and the additional_info columns are 0 and 1.
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/InfoMovedPost2First.csv');
    }

    /**
     * Info 1 is handed over from post 1 to post 2, post 2 first (datamap order for DataHandler,
     * order of the update calls for Extbase). The existing info row moves to post 2 and keeps its
     * name, the additional_info columns are 0 for post 1 and 1 for post 2, and nothing is deleted.
     *
     * @see movingAdditionalInfoFromPost1ToPost2Post2FirstByCore()
     */
    #[Test]
    public function movingAdditionalInfoFromPost1ToPost2Post2FirstByExtbase(): void
    {
        // Given: Post 1 owns the only additional info 1, post 2 owns none.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/ImportInfo.csv');
        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
        $postRepository = $this->get(PostRepository::class);
        $post1 = $postRepository->findByUid(1);
        $post2 = $postRepository->findByUid(2);

        // When: the info is moved from post 1 to post 2 and both are updated, post 2 first.
        $info = $post1->getAdditionalInfo();
        $post1->setAdditionalInfo(null);
        $post2->setAdditionalInfo($info);
        $postRepository->update($post2);
        $postRepository->update($post1);
        $this->get(PersistenceManager::class)->persistAll();

        // Then: info 1 belongs to post 2 with its name kept, is not deleted, and the additional_info columns are 0 and 1.
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ToOneRelationMove/InfoMovedPost2First.csv');
    }
}
