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

namespace TYPO3\CMS\Backend\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Event\LoginAttemptFailedEvent;
use TYPO3\CMS\Core\Authentication\Event\MfaVerificationFailedEvent;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Log\LogDataTrait;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\SysLog\Action\Login as SystemLogLoginAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sends out an email for failed logins in TYPO3 Backend when a certain threshold of failed logins
 * during a certain timeframe has happened.
 *
 * Relevant settings:
 * $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr']
 * $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_period']
 * $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_max_attempts']
 *
 * @internal this class is not part of the TYPO3 Core API as this is a concrete event listener implementation
 */
final class FailedLoginAttemptNotification
{
    use LogDataTrait;

    private string $notificationRecipientEmailAddress;
    private string $warningPeriod;
    private ?\DateInterval $warningPeriodInterval = null;
    private int $failedLoginAttemptsThreshold;

    /**
     * @param string|null $notificationRecipientEmailAddress The receiver of the notification
     * @param string|null $warningPeriod Time span (PHP relative format, e.g. "1 hour") within which failed logins are collected, empty for no time limit
     * @param int|null $failedLoginAttemptsThreshold The number of failed logins that is accepted before an email to $notificationRecipientEmailAddress is sent
     */
    public function __construct(
        private readonly TemplatedEmailFactory $templatedEmailFactory,
        private readonly MailerInterface $mailer,
        private readonly ConnectionPool $connectionPool,
        ?string $notificationRecipientEmailAddress = null,
        ?string $warningPeriod = null,
        ?int $failedLoginAttemptsThreshold = null,
    ) {
        $this->notificationRecipientEmailAddress = $notificationRecipientEmailAddress ?? (string)($GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr'] ?? '');
        $this->warningPeriod = trim($warningPeriod ?? (string)($GLOBALS['TYPO3_CONF_VARS']['BE']['warning_period'] ?? '1 hour'));
        if ($this->warningPeriod !== '') {
            try {
                $this->warningPeriodInterval = \DateInterval::createFromDateString($this->warningPeriod);
            } catch (\DateMalformedIntervalStringException) {
                $this->warningPeriod = '1 hour';
                $this->warningPeriodInterval = new \DateInterval('PT1H');
            }
        }
        $this->failedLoginAttemptsThreshold = max(0, $failedLoginAttemptsThreshold ?? (int)($GLOBALS['TYPO3_CONF_VARS']['BE']['warning_max_attempts'] ?? 3));
    }

    /**
     * Sends a warning email if there has been a certain amount of failed logins during a period.
     * If a login fails, this function is called. It will look up the sys_log to see if there
     * have been more than $failedLoginAttemptsThreshold failed logins within $warningPeriod
     * (empty means no time limit). If so, an email with a warning is sent.
     * This also includes failed multi-factor authentication failures.
     */
    #[AsEventListener(identifier: 'typo3/cms-backend/failed-login-attempt-notification', event: LoginAttemptFailedEvent::class)]
    #[AsEventListener(identifier: 'typo3/cms-backend/failed-mfa-verification-notification', event: MfaVerificationFailedEvent::class)]
    public function __invoke(LoginAttemptFailedEvent|MfaVerificationFailedEvent $event): void
    {
        if (!$event->isBackendAttempt()) {
            // This notification only works for backend users
            return;
        }
        if (!GeneralUtility::validEmail($this->notificationRecipientEmailAddress)) {
            return;
        }

        /** @var BackendUserAuthentication $user */
        $user = $event->getUser();
        $loginFailures = $this->getLoginFailures($this->getEarliestTimeToCheckForFailures());
        // Check for more than a maximum number of login failures with the last period
        if (count($loginFailures) > $this->failedLoginAttemptsThreshold) {
            // OK, so there were more than the max allowed number of login failures - so we will send an email then.
            $this->sendLoginAttemptEmail($loginFailures, $event->getRequest());
            // Login failure attempt written to log, which will be picked up later-on again
            $user->writelog(
                SystemLogType::LOGIN,
                SystemLogLoginAction::SEND_FAILURE_WARNING_EMAIL,
                SystemLogErrorClassification::MESSAGE,
                null,
                'Failure warning (%s failures within %s) sent by email to %s',
                [count($loginFailures), $this->warningPeriodInterval !== null ? $this->warningPeriod : 'no time limit', $this->notificationRecipientEmailAddress]
            );
        }
    }

    private function getEarliestTimeToCheckForFailures(): int
    {
        if ($this->warningPeriodInterval === null) {
            return 0;
        }
        return new \DateTimeImmutable('@' . $GLOBALS['EXEC_TIME'])->sub($this->warningPeriodInterval)->getTimestamp();
    }

    /**
     * Retrieves all failed logins within a given timeframe until now.
     *
     * @param int $earliestTimeToCheckForFailures A UNIX timestamp that acts as the "earliest" date to check within the logs
     * @return array a list of sys_log entries since the earliest, or empty if no entries have been logged
     */
    private function getLoginFailures(int $earliestTimeToCheckForFailures): array
    {
        // Get last flag set in the log for sending an email
        // If a notification was e.g. sent 20mins ago, only check the entries of the last 20 minutes
        $queryBuilder = $this->createPreparedQueryBuilder($earliestTimeToCheckForFailures, SystemLogLoginAction::SEND_FAILURE_WARNING_EMAIL);
        $statement = $queryBuilder
            ->select('tstamp')
            ->orderBy('tstamp', 'DESC')
            ->setMaxResults(1)
            ->executeQuery();
        if ($lastTimeANotificationWasSent = $statement->fetchOne()) {
            $earliestTimeToCheckForFailures = (int)$lastTimeANotificationWasSent;
        }
        $queryBuilder = $this->createPreparedQueryBuilder($earliestTimeToCheckForFailures, SystemLogLoginAction::ATTEMPT);
        return $queryBuilder
            ->select('*')
            ->orderBy('tstamp')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Sends out an email if the number of attempts have exceeded a limit.
     *
     * @param array $previousFailures sys_log entries that have been logged since the last time a notification was sent
     */
    private function sendLoginAttemptEmail(array $previousFailures, ServerRequestInterface $request): void
    {
        $emailData = [];
        foreach ($previousFailures as $row) {
            $text = $this->formatLogDetails($row['details'] ?? '', $row['log_data'] ?? '');
            if ((int)$row['type'] === SystemLogType::LOGIN) {
                $text = str_replace('###IP###', $row['IP'], $text);
            }
            $emailData[] = [
                'row' => $row,
                'text' => $text,
            ];
        }
        $email = $this->templatedEmailFactory->create($request)
            ->to($this->notificationRecipientEmailAddress)
            ->setTemplate('Security/LoginAttemptFailedWarning')
            ->assign('lines', $emailData);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            // Sending mail failed. Probably broken smtp setup.
            // @todo Maybe log that sending mail failed.
        }
    }

    private function createPreparedQueryBuilder(int $earliestLogDate, int $loginAction): QueryBuilder
    {
        $queryBuilder = $this->connectionPool
            ->getQueryBuilderForTable('sys_log');
        $queryBuilder
            ->from('sys_log')
            ->where(
                $queryBuilder->expr()->eq(
                    'type',
                    $queryBuilder->createNamedParameter(SystemLogType::LOGIN, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'action',
                    $queryBuilder->createNamedParameter($loginAction, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->gt(
                    'tstamp',
                    $queryBuilder->createNamedParameter($earliestLogDate, Connection::PARAM_INT)
                )
            );
        return $queryBuilder;
    }
}
