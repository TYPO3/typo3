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

namespace TYPO3\CMS\Reports\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\ExtendedStatusProviderInterface;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\CMS\Reports\RequestAwareStatusProviderInterface;
use TYPO3\CMS\Reports\Service\StatusService;
use TYPO3\CMS\Reports\Status as StatusValue;
use TYPO3\CMS\Reports\StatusProviderInterface;
use TYPO3\CMS\Reports\Tests\Unit\Service\Fixtures\DetailedStatusProvider;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class StatusServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $mockLanguageService = $this->getMockBuilder(LanguageService::class)->disableOriginalConstructor()->getMock();
        $GLOBALS['LANG'] = $mockLanguageService;
    }

    #[Test]
    public function getSystemStatusCollectsAllStatusProvider(): void
    {
        $statusProviderArguments = [
            [
                [
                    new StatusValue('Status 1', 'Value 1', 'Message 1'),
                ],
                'StatusProvider 1',
                false,
            ],
            [
                [
                    new StatusValue('Status 1', 'Value 1', 'Message 1'),
                    new StatusValue('Status 2', 'Value 2', 'Message 2'),
                ],
                'StatusProvider 2',
                false,
            ],
            [
                [],
                'StatusProvider 3',
                true,
            ],
        ];

        $subject = $this->createSubject($statusProviderArguments);
        $request = new ServerRequest();
        $httpHeader = ['Test-Header', 'test'];
        $request = $request->withHeader(...$httpHeader);
        $result = $subject->getSystemStatus($request);

        self::assertCount(count($statusProviderArguments), $result);
        self::assertArrayHasKey($statusProviderArguments[0][1], $result);
        self::assertArrayHasKey($statusProviderArguments[1][1], $result);
        self::assertArrayHasKey($statusProviderArguments[2][1], $result);
        self::assertSame($statusProviderArguments[0][0], $result[$statusProviderArguments[0][1]]);
        self::assertSame($statusProviderArguments[1][0], $result[$statusProviderArguments[1][1]]);
        self::assertSame($httpHeader[0], $result[$statusProviderArguments[2][1]][0]->getTitle());
        self::assertSame($httpHeader[1], $result[$statusProviderArguments[2][1]][0]->getValue());
    }

    #[Test]
    public function getDetailedSystemStatusCollectsAllStatusProviders(): void
    {
        $plainStatuses = [
            new StatusValue('Status 1', 'Value 1', 'Message 1'),
            new StatusValue('Status 2', 'Value 2', 'Message 2'),
        ];
        $detailedStatuses = [
            new StatusValue('Detailed status', 'Detailed value', 'Detailed message'),
        ];
        $subject = $this->createSubjectWithProviders(
            $this->createStatusProvider($plainStatuses, 'StatusProvider 1'),
            $this->createStatusProvider([], 'StatusProvider 2', true),
            new DetailedStatusProvider('StatusProvider 3', $detailedStatuses),
        );

        $result = $subject->getDetailedSystemStatus();

        self::assertSame(['StatusProvider 1', 'StatusProvider 2', 'StatusProvider 3'], array_keys($result));
        self::assertSame($plainStatuses, $result['StatusProvider 1']);
        self::assertSame('No request', $result['StatusProvider 2'][0]->getTitle());
        self::assertSame($detailedStatuses, $result['StatusProvider 3']);
    }

    #[Test]
    public function getDetailedSystemStatusReportsFailingStatusProviderAsError(): void
    {
        $statuses = [new StatusValue('Status 1', 'Value 1', 'Message 1')];
        $failingStatusProvider = new class implements StatusProviderInterface {
            public function getStatus(): array
            {
                throw new \RuntimeException('Remote service unavailable', 1794290819);
            }

            public function getLabel(): string
            {
                return 'Failing provider';
            }
        };
        $subject = $this->createSubjectWithProviders(
            $failingStatusProvider,
            $this->createStatusProvider($statuses, 'StatusProvider 2'),
        );

        $result = $subject->getDetailedSystemStatus();

        self::assertCount(1, $result['Failing provider']);
        $failedStatus = $result['Failing provider'][0];
        self::assertSame(ContextualFeedbackSeverity::ERROR, $failedStatus->getSeverity());
        self::assertSame($failingStatusProvider::class, $failedStatus->getTitle());
        self::assertStringContainsString('Remote service unavailable', $failedStatus->getMessage());
        self::assertSame($statuses, $result['StatusProvider 2']);
    }

    #[Test]
    public function storeHighestSeverityStoresSeverityOfGivenStatusesWithoutRunningProvidersAgain(): void
    {
        $provider = new class implements StatusProviderInterface {
            public int $calls = 0;

            public function getStatus(): array
            {
                $this->calls++;
                return [];
            }

            public function getLabel(): string
            {
                return 'counting';
            }
        };
        $registry = $this->createMock(Registry::class);
        $registry->expects($this->once())->method('set')->with(
            'tx_reports',
            'status.highestSeverity',
            ContextualFeedbackSeverity::WARNING->value
        );
        $subject = new StatusService(new StatusRegistry([$provider]), $registry);

        $subject->storeHighestSeverity([
            'provider' => [
                'ok' => new StatusValue('OK', 'ok', 'ok', ContextualFeedbackSeverity::OK),
                'warning' => new StatusValue('Warning', 'warn', 'warn', ContextualFeedbackSeverity::WARNING),
            ],
        ]);

        self::assertSame(0, $provider->calls);
    }

    /**
     * @param array<array{0: StatusValue[], 1: string, 2?: bool, 3?: bool}> $statusProviderArguments
     */
    private function createSubject(array $statusProviderArguments): StatusService
    {
        $registry = $this->getMockBuilder(Registry::class)->disableOriginalConstructor()->getMock();
        $statusRegistry = new StatusRegistry($this->generateStatusProviders($statusProviderArguments));

        return new StatusService($statusRegistry, $registry);
    }

    private function createSubjectWithProviders(StatusProviderInterface ...$statusProviders): StatusService
    {
        return new StatusService(new StatusRegistry($statusProviders), self::createStub(Registry::class));
    }

    /**
     * @param array<array{0: StatusValue[], 1: string, 2?: bool, 3?: bool}> $statusProviderArgumentsList
     */
    private function generateStatusProviders(array $statusProviderArgumentsList): \Generator
    {
        foreach ($statusProviderArgumentsList as $statusProviderArguments) {
            yield $this->createStatusProvider(...$statusProviderArguments);
        }
    }

    /**
     * @param StatusValue[] $statuses
     */
    private function createStatusProvider(array $statuses, string $label, bool $requestAware = false, bool $extended = false): StatusProviderInterface
    {
        if ($requestAware) {
            return new class ($label) implements RequestAwareStatusProviderInterface {
                public function __construct(
                    private readonly string $label,
                ) {}

                public function getStatus(?ServerRequestInterface $request = null): array
                {
                    if ($request === null) {
                        return [new StatusValue('No request', '')];
                    }
                    $statuses = [];
                    foreach ($request->getHeaders() as $key => $header) {
                        $statuses[] = new StatusValue($key, $header[0], 'status from request');
                    }
                    return $statuses;
                }

                public function getLabel(): string
                {
                    return $this->label;
                }
            };
        }

        if ($extended) {
            return new class ($statuses, $label) implements StatusProviderInterface, ExtendedStatusProviderInterface {
                public function __construct(
                    private readonly array $statuses,
                    private readonly string $label,
                ) {}

                public function getStatus(): array
                {
                    return $this->statuses;
                }

                public function getLabel(): string
                {
                    return $this->label;
                }

                public function getDetailedStatus(): array
                {
                    return $this->statuses;
                }
            };
        }

        return new class ($statuses, $label) implements StatusProviderInterface {
            public function __construct(
                private readonly array $statuses,
                private readonly string $label,
            ) {}

            public function getStatus(): array
            {
                return $this->statuses;
            }

            public function getLabel(): string
            {
                return $this->label;
            }
        };
    }
}
