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
        $mockLanguageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $mockLanguageService;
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
    public function getSystemStatusPassesRequestAndUsesRegularStatusOfDetailedProviders(): void
    {
        $plainStatuses = [new StatusValue('Status 1', 'Value 1', 'Message 1')];
        $subject = $this->createSubjectWithProviders(
            $this->createStatusProvider([], 'Request aware', true),
            new DetailedStatusProvider('Detailed', [new StatusValue('Detailed status', '')]),
            $this->createStatusProvider($plainStatuses, 'Detailed'),
        );
        $request = new ServerRequest()->withHeader('Test-Header', 'test');

        $result = $subject->getSystemStatus($request);

        self::assertSame(['Request aware', 'Detailed'], array_keys($result));
        self::assertSame('Test-Header', $result['Request aware'][0]->getTitle());
        self::assertSame('test', $result['Request aware'][0]->getValue());
        self::assertCount(2, $result['Detailed']);
        self::assertSame('Short status', $result['Detailed'][0]->getTitle());
        self::assertSame($plainStatuses[0], $result['Detailed'][1]);
    }

    #[Test]
    public function getSystemStatusRunsProvidersOfRequestedGroupOnly(): void
    {
        $statuses = [new StatusValue('Status 1', 'Value 1', 'Message 1')];
        $otherProvider = new class implements StatusProviderInterface {
            public function getStatus(): array
            {
                throw new \LogicException('Provider of another group must not run', 1797606583);
            }

            public function getLabel(): string
            {
                return 'Other';
            }
        };
        $subject = $this->createSubjectWithProviders(
            $this->createStatusProvider($statuses, 'Requested'),
            $otherProvider,
        );

        self::assertSame(['Requested' => $statuses], $subject->getSystemStatus(null, 'Requested'));
        self::assertSame([], $subject->getSystemStatus(null, 'Unknown'));
    }

    #[Test]
    public function getSystemStatusStoresNoSeverity(): void
    {
        $registry = $this->createMock(Registry::class);
        $registry->expects($this->never())->method('set');
        $subject = new StatusService(
            new StatusRegistry([
                $this->createStatusProvider(
                    [new StatusValue('Warning', 'Value', 'Message', ContextualFeedbackSeverity::WARNING)],
                    'StatusProvider 1'
                ),
            ]),
            $registry
        );

        $subject->getSystemStatus();
        $subject->getSystemStatus(new ServerRequest(), 'StatusProvider 1');
    }

    private function createSubjectWithProviders(StatusProviderInterface ...$statusProviders): StatusService
    {
        return new StatusService(new StatusRegistry($statusProviders), self::createStub(Registry::class));
    }

    /**
     * @param StatusValue[] $statuses
     */
    private function createStatusProvider(array $statuses, string $label, bool $requestAware = false): StatusProviderInterface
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
