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

namespace TYPO3\CMS\Core\Tests\Functional\Session\Backend;

use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Session\Backend\DatabaseSessionBackend;
use TYPO3\CMS\Core\Session\Backend\Exception\SessionNotCreatedException;
use TYPO3\CMS\Core\Session\Backend\Exception\SessionNotFoundException;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DatabaseSessionBackendTest extends FunctionalTestCase
{
    private DatabaseSessionBackend $subject;

    private array $testSessionRecord = [
        // DatabaseSessionBackend::hash('randomSessionId') with encryption key 12345
        'ses_id' => 'ef88b5c11865f33ab671a1dfb36868e9641bbb2f917980e35f76d9f70b407122',
        'ses_userid' => 1,
        // serialize(['foo' => 'bar', 'boo' => 'far'])
        'ses_data' => 'a:2:{s:3:"foo";s:3:"bar";s:3:"boo";s:3:"far";}',
    ];

    /**
     * Set configuration for DatabaseSessionBackend
     */
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = '12345';

        $this->subject = $this->get(DatabaseSessionBackend::class);
        $this->subject->initialize('default', [
            'table' => 'fe_sessions',
            'has_anonymous' => true,
        ]);
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function canValidateSessionBackend(): void
    {
        $this->subject->validateConfiguration();
    }

    #[Test]
    public function sessionDataIsStoredProperly(): void
    {
        $record = $this->subject->set('randomSessionId', $this->testSessionRecord);

        $expected = array_merge($this->testSessionRecord, ['ses_tstamp' => $GLOBALS['EXEC_TIME']]);

        self::assertEquals($expected, $record);
        self::assertSame($expected['ses_data'], $this->subject->get('randomSessionId')['ses_data']);
        self::assertSame($expected['ses_userid'], (int)$this->subject->get('randomSessionId')['ses_userid']);
    }

    #[Test]
    public function anonymousSessionDataIsStoredProperly(): void
    {
        $record = $this->subject->set('randomSessionId', array_merge($this->testSessionRecord, ['ses_userid' => 0]));

        $expected = array_merge($this->testSessionRecord, ['ses_userid' => 0, 'ses_tstamp' => $GLOBALS['EXEC_TIME']]);

        self::assertEquals($expected, $record);
        self::assertSame($expected['ses_data'], $this->subject->get('randomSessionId')['ses_data']);
        self::assertSame($expected['ses_userid'], (int)$this->subject->get('randomSessionId')['ses_userid']);
    }

    #[Test]
    public function throwExceptionOnNonExistingSessionId(): void
    {
        $this->expectException(SessionNotFoundException::class);
        $this->expectExceptionCode(1481885483);
        $this->subject->get('IDoNotExist');
    }

    #[Test]
    public function mergeSessionDataWithNewData(): void
    {
        $this->subject->set('randomSessionId', $this->testSessionRecord);

        $updateData = [
            'ses_data' => serialize(['foo' => 'baz', 'idontwantto' => 'set the world on fire']),
            'ses_tstamp' => $GLOBALS['EXEC_TIME'],
        ];
        $expectedMergedData = array_merge($this->testSessionRecord, $updateData);
        $this->subject->update('randomSessionId', $updateData);
        $fetchedRecord = $this->subject->get('randomSessionId');
        self::assertSame($expectedMergedData['ses_data'], $fetchedRecord['ses_data']);
        self::assertSame($expectedMergedData['ses_userid'], (int)$fetchedRecord['ses_userid']);
    }

    #[Test]
    public function existingSessionMustNotBeOverridden(): void
    {
        $this->expectException(SessionNotCreatedException::class);
        $this->expectExceptionCode(1481895005);

        $this->subject->set('randomSessionId', $this->testSessionRecord);

        $newData = array_merge($this->testSessionRecord, ['ses_data' => serialize(['foo' => 'baz', 'idontwantto' => 'set the world on fire'])]);
        $this->subject->set('randomSessionId', $newData);
    }

    #[Test]
    public function cannotChangeSessionId(): void
    {
        $this->subject->set('randomSessionId', $this->testSessionRecord);

        $newSessionId = 'newRandomSessionId';
        $newData = $this->testSessionRecord;
        $newData['ses_id'] = $newSessionId;

        // old session id has to exist, no exception must be thrown at this point
        $this->subject->get('randomSessionId');

        // Change session id
        $this->subject->update('randomSessionId', $newData);

        // no session with key newRandomSessionId should exist
        $this->expectException(SessionNotFoundException::class);
        $this->expectExceptionCode(1481885483);
        $this->subject->get('newRandomSessionId');
    }

    #[Test]
    public function sessionGetsDestroyed(): void
    {
        $this->subject->set('randomSessionId', $this->testSessionRecord);

        // Remove session
        self::assertTrue($this->subject->remove('randomSessionId'));

        // Check if session was really removed
        $this->expectException(SessionNotFoundException::class);
        $this->expectExceptionCode(1481885483);
        $this->subject->get('randomSessionId');
    }

    #[Test]
    public function canLoadAllSessions(): void
    {
        $this->subject->set('randomSessionId', $this->testSessionRecord);
        $this->subject->set('randomSessionId2', $this->testSessionRecord);

        // Check if session was really removed
        self::assertCount(2, $this->subject->getAll());
    }

    #[Test]
    public function getByUserIdReturnsOnlySessionsOfGivenUser(): void
    {
        $this->subject->set('randomSessionId', $this->testSessionRecord);
        $this->subject->set('otherUserSessionId', array_merge($this->testSessionRecord, ['ses_userid' => 2]));
        $this->subject->set('anonymousSessionId', array_merge($this->testSessionRecord, ['ses_userid' => 0]));

        $sessions = $this->subject->getByUserId(1);

        self::assertSame([$this->testSessionRecord['ses_id']], array_column($sessions, 'ses_id'));
        self::assertSame([], $this->subject->getByUserId(3));
    }

    #[Test]
    public function canCollectGarbage(): void
    {
        $GLOBALS['EXEC_TIME'] = 150;
        $authenticatedSession = array_merge($this->testSessionRecord, ['ses_id' => 'authenticatedSession']);
        $anonymousSession = array_merge($this->testSessionRecord, ['ses_id' => 'anonymousSession', 'ses_userid' => 0]);

        $this->subject->set('authenticatedSession', $authenticatedSession);
        $this->subject->set('anonymousSession', $anonymousSession);

        // Assert that we set authenticated session correctly
        self::assertSame(
            $authenticatedSession['ses_data'],
            $this->subject->get('authenticatedSession')['ses_data']
        );
        self::assertSame(
            $authenticatedSession['ses_userid'],
            (int)$this->subject->get('authenticatedSession')['ses_userid']
        );

        // assert that we set anonymous session correctly
        self::assertSame(
            $anonymousSession['ses_data'],
            $this->subject->get('anonymousSession')['ses_data']
        );

        // Run the garbage collection
        $GLOBALS['EXEC_TIME'] = 200;
        // 150 + 10 < 200 but 150 + 60 >= 200
        $this->subject->collectGarbage(60, 10);

        // Authenticated session should still be there
        self::assertSame(
            $authenticatedSession['ses_data'],
            $this->subject->get('authenticatedSession')['ses_data']
        );
        self::assertSame(
            $authenticatedSession['ses_userid'],
            (int)$this->subject->get('authenticatedSession')['ses_userid']
        );

        // Non-authenticated session should be removed
        $this->expectException(SessionNotFoundException::class);
        $this->expectExceptionCode(1481885483);
        $this->subject->get('anonymousSession');
    }

    #[Test]
    public function canPartiallyUpdateAfterGet(): void
    {
        $updatedRecord = array_merge(
            $this->testSessionRecord,
            ['ses_tstamp' => $GLOBALS['EXEC_TIME']]
        );
        $sessionId = 'randomSessionId';
        $this->subject->set($sessionId, $this->testSessionRecord);
        $this->subject->update($sessionId, []);
        self::assertSame($updatedRecord['ses_data'], $this->subject->get($sessionId)['ses_data']);
    }
}
