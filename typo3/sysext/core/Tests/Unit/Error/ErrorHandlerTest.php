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

namespace TYPO3\CMS\Core\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Error\ErrorHandler;
use TYPO3\CMS\Core\Error\ErrorHandlerInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Testcase for the ErrorHandler class.
 */
final class ErrorHandlerTest extends UnitTestCase
{
    // These are borrowed from DefaultConfiguration.php.
    protected const DEFAULT_ERROR_HANDLER_LEVELS = E_ALL & ~(E_NOTICE | E_COMPILE_WARNING | E_COMPILE_ERROR | E_CORE_WARNING | E_CORE_ERROR | E_PARSE | E_ERROR);
    protected const DEFAULT_EXCEPTIONAL_ERROR_LEVELS = E_ALL & ~(E_NOTICE | E_COMPILE_WARNING | E_COMPILE_ERROR | E_CORE_WARNING | E_CORE_ERROR | E_PARSE | E_ERROR | E_DEPRECATED | E_USER_DEPRECATED | E_WARNING | E_USER_ERROR | E_USER_NOTICE | E_USER_WARNING);
    protected bool $backupEnvironment = true;

    private LoggerInterface $trackingLogger;

    private array $serverBackup = [];

    /**
     * Sets up this test case.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->serverBackup = $_SERVER;

        $this->trackingLogger = new class implements LoggerInterface {
            use LoggerTrait;
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    // @phpstan-ignore attributes.forbidden.methodScope (to avoid inconsistencies when testing our custom error handler)
    #[WithoutErrorHandler]
    #[Test]
    #[DataProvider('errorTests')]
    public function errorHandlerLogsCorrectly(
        int $levelsToHandle,
        int $levelsToThrow,
        int $levelToTrigger,
        string $message,
        string $file,
        int $line,
        ?bool $expectedReturn,
        ?string $deprecationsLogMessage,
        ?string $deprecationsLogLevel,
        ?string $errorsLogMessage,
        ?string $errorsLogLevel,
        ?string $exceptionMessage
    ): void {
        $logManager = new class extends LogManager implements LogManagerInterface {
            protected array $loggers = [];

            public function getLogger(string $name = ''): LoggerInterface
            {
                return $this->loggers[$name];
            }

            public function setLogger(string $name, LoggerInterface $logger): self
            {
                $this->loggers[$name] = $logger;
                return $this;
            }
        };

        $subject = new ErrorHandler($levelsToHandle);
        $subject->setExceptionalErrors($levelsToThrow);
        $logManager->setLogger('TYPO3.CMS.deprecations', clone $this->trackingLogger);
        // disabled until the new logger is in place
        // $logManager->setLogger('TYPO3.CMS.php_errors', clone $this->trackingLogger);
        $subject->setLogManager($logManager);

        try {
            $return = $subject->handleError($levelToTrigger, $message, $file, $line);
        } catch (\Exception $e) {
            if ($exceptionMessage) {
                self::assertEquals($exceptionMessage, $e->getMessage());
                return;
            }
            // An exception happened when it shouldn't; let PHPUnit deal with it.
            throw $e;
        }
        self::assertNull($exceptionMessage);
        self::assertEquals($expectedReturn, $return);
        if ($deprecationsLogMessage) {
            $deprecationLogger = $logManager->getLogger('TYPO3.CMS.deprecations');
            if (property_exists($deprecationLogger, 'records')) {
                self::assertEquals($deprecationsLogMessage, $deprecationLogger->records[0]['message']);
                self::assertEquals($deprecationsLogLevel, $deprecationLogger->records[0]['level']);
            }
        }
        /**
         * disabled until the new channel is in place
         * if ($errorsLogMessage) {
         *    self::assertEquals($errorsLogMessage, $logManager->getLogger('TYPO3.CMS.php_errors')->records[0]['message']);
         *    self::assertEquals($errorsLogLevel, $logManager->getLogger('TYPO3.CMS.php_errors')->records[0]['level']);
         * }
         */
    }

    // @phpstan-ignore attributes.forbidden.methodScope (to avoid inconsistencies when testing our custom error handler)
    #[WithoutErrorHandler]
    #[Test]
    public function deprecationIsNotLoggedWithoutLogManager(): void
    {
        $logManager = $this->createMock(LogManager::class);
        $logManager->expects($this->never())->method('getLogger');
        $container = new Container();
        $container->set(LogManager::class, $logManager);
        GeneralUtility::setContainer($container);

        $subject = new ErrorHandler(self::DEFAULT_ERROR_HANDLER_LEVELS);

        self::assertTrue($subject->handleError(E_USER_DEPRECATED, 'Stop doing that', 'foo.php', 42));
    }

    public static function requestUrlInLogContextDataProvider(): iterable
    {
        yield 'web request with anonymized token' => [
            'cli' => false,
            'expectedContext' => [
                'request_url' => 'https://example.com/typo3/module/web/layout?token=--AnonymizedToken--&id=1',
                'request_user_agent' => 'ExampleBot/1.0',
            ],
        ];
        yield 'command line' => [
            'cli' => true,
            'expectedContext' => [],
        ];
    }

    // @phpstan-ignore attributes.forbidden.methodScope (to avoid inconsistencies when testing our custom error handler)
    #[WithoutErrorHandler]
    #[Test]
    #[DataProvider('requestUrlInLogContextDataProvider')]
    public function errorLogEntryContainsRequestUrlOnlyInWebContext(bool $cli, array $expectedContext): void
    {
        Environment::initialize(
            Environment::getContext(),
            $cli,
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
        $_SERVER['HTTP_HOST'] = 'example.com';
        $_SERVER['REQUEST_URI'] = '/typo3/module/web/layout?token=' . str_repeat('a', 40) . '&id=1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_USER_AGENT'] = 'ExampleBot/1.0';
        $logger = new class implements LoggerInterface {
            use LoggerTrait;
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };

        $subject = new ErrorHandler(self::DEFAULT_ERROR_HANDLER_LEVELS);
        $subject->setLogger($logger);
        $subject->handleError(E_WARNING, 'A bad thing happened', 'foo.php', 42);

        self::assertSame(
            [
                [
                    'level' => LogLevel::WARNING,
                    'message' => 'Core: Error handler (BE): PHP Warning: A bad thing happened in foo.php line 42',
                    'context' => $expectedContext,
                ],
            ],
            $logger->records
        );
    }

    public static function errorTests(): iterable
    {
        // @todo Clean up the code base so the defaults can change to report notices.
        yield 'defaults ignore a notice' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_NOTICE,
            'message' => 'A slightly bad thing happened',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::ERROR_HANDLED,
            'deprecationsLogMessage' => null,
            'deprecationsLogLevel' => null,
            'errorsLogMessage' => null,
            'errorsLogLevel' => null,
            'exceptionMessage' => null,
        ];
        yield 'defaults log a warning' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_WARNING,
            'message' => 'A bad thing happened',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::ERROR_HANDLED,
            'deprecationsLogMessage' => null,
            'deprecationsLogLevel' => LogLevel::NOTICE,
            'errorsLogMessage' => 'Core: Error handler (BE): PHP Warning: A bad thing happened in foo.php line 42',
            'errorsLogLevel' => LogLevel::WARNING,
            'exceptionMessage' => null,
        ];
        // @todo Currently Errors are supressed by default. This seems unwise, but changing it is a separate task.
        /*
        yield 'defaults log an error' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_ERROR,
            'message' => 'A very bad thing happened',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::ERROR_HANDLED,
            'deprecationsLogMessage' => null,
            'deprecationsLogLevel' => null,
            'errorsLogMessage' => 'Core: Error handler (BE): PHP Error: A very bad thing happened in foo.php line 42',
            'errorsLogLevel' => LogLevel::ERROR,
            'exceptionMessage' => null,
        ];
        */
        yield 'user deprecations are logged' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_USER_DEPRECATED,
            'message' => 'Stop doing that',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::ERROR_HANDLED,
            'deprecationsLogMessage' => 'Core: Error handler (BE): TYPO3 Deprecation Notice: Stop doing that in foo.php line 42',
            'deprecationsLogLevel' => LogLevel::NOTICE,
            'errorsLogMessage' => null,
            'errorsLogLevel' => null,
            'exceptionMessage' => null,
        ];
        // @todo These ought to get logged to the deprecations channel.
        yield 'system deprecations are logged' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_DEPRECATED,
            'message' => 'Stop doing that',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::ERROR_HANDLED,
            'deprecationsLogMessage' => 'Core: Error handler (BE): PHP Runtime Deprecation Notice: Stop doing that in foo.php line 42',
            'deprecationsLogLevel' => LogLevel::NOTICE,
            'errorsLogMessage' => '',
            'errorsLogLevel' => null,
            'exceptionMessage' => null,
        ];
        yield 'user errors are logged but continue to PHP' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS,
            'levelToTrigger' =>  E_USER_ERROR,
            'message' => 'A horrible thing happened',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => ErrorHandlerInterface::PROPAGATE_ERROR,
            'deprecationsLogMessage' => null,
            'deprecationsLogLevel' => null,
            'errorsLogMessage' => 'Core: Error handler (BE): PHP User Error: A horrible thing happened in foo.php line 42',
            'errorsLogLevel' => LogLevel::ERROR,
            'exceptionMessage' => null,
        ];
        yield 'can force errors to exceptions' => [
            'levelsToHandle' => self::DEFAULT_ERROR_HANDLER_LEVELS | E_WARNING,
            'levelsToThrow' => self::DEFAULT_EXCEPTIONAL_ERROR_LEVELS | E_WARNING,
            'levelToTrigger' =>  E_WARNING,
            'message' => 'A throwable thing happened',
            'file' => 'foo.php',
            'line' => 42,
            'expectedReturn' => null,
            'deprecationsLogMessage' => null,
            'deprecationsLogLevel' => null,
            'errorsLogMessage' => null,
            'errorsLogLevel' => LogLevel::ERROR,
            'exceptionMessage' => 'PHP Warning: A throwable thing happened in foo.php line 42',
        ];
    }
}
