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

namespace TYPO3\CMS\Backend\Tests\Functional\Security\ContentSecurityPolicy;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Security\ContentSecurityPolicy\CspAjaxController;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationSuggestion;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\Report;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\ReportDetails;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\ReportRepository;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\ReportStatus;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CspAjaxControllerTest extends FunctionalTestCase
{
    private CspAjaxController $subject;
    private ReportRepository $reportRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['systemMaintainers'] = [1];
        $this->setUpBackendUser(1);
        $this->subject = $this->get(CspAjaxController::class);
        $this->reportRepository = $this->get(ReportRepository::class);
    }

    #[Test]
    public function mutateReportActionHandlesReportsOfAnAlreadyExistingResolution(): void
    {
        $firstReport = $this->createReport('first-summary');
        $secondReport = $this->createReport('second-summary');
        $this->reportRepository->add($firstReport);
        $this->reportRepository->add($secondReport);
        $suggestion = $this->createSuggestion();

        $this->subject->handleRequest($this->createMutateRequest($suggestion, 'first-summary'));
        $response = $this->subject->handleRequest($this->createMutateRequest($suggestion, 'second-summary'));

        $data = json_decode((string)$response->getBody(), true);
        self::assertSame([(string)$secondReport->uuid], $data['uuids'] ?? null);
        self::assertSame(ReportStatus::Handled, $this->reportRepository->findByUuid($secondReport->uuid)?->status);
    }

    #[Test]
    public function mutateReportActionReturnsEmptyUuidListWithoutMatchingReports(): void
    {
        $response = $this->subject->handleRequest($this->createMutateRequest($this->createSuggestion(), 'unknown-summary'));

        $data = json_decode((string)$response->getBody(), true);
        self::assertSame(['initiators' => ['unknown-summary'], 'uuids' => []], $data);
    }

    private function createSuggestion(): MutationSuggestion
    {
        return new MutationSuggestion(
            new MutationCollection(new Mutation(MutationMode::Extend, Directive::ImgSrc, new UriValue('https://example.org'))),
            'test-suggestion',
        );
    }

    private function createReport(string $summary): Report
    {
        return new Report(
            Scope::backend(),
            ReportStatus::New,
            1234567899,
            [],
            new ReportDetails(['document-uri' => 'https://example.org/', 'effective-directive' => 'img-src']),
            $summary,
        );
    }

    private function createMutateRequest(MutationSuggestion $suggestion, string $summary): ServerRequestInterface
    {
        return (new ServerRequest('https://example.com/typo3/ajax/csp', 'POST'))->withParsedBody([
            'action' => 'mutateReport',
            'scope' => (string)Scope::backend(),
            'hmac' => $suggestion->hmac(),
            'suggestion' => json_decode(json_encode($suggestion), true),
            'summaries' => [$summary],
        ]);
    }
}
