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

namespace TYPO3\CMS\Backend\Tests\Unit\Preview\Frame;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Preview\Frame\PreviewFrameSources;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Preview\PreviewBase;
use TYPO3\CMS\Core\Preview\PreviewHosts;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Policy;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\PolicyRegistry;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PreviewFrameSourcesTest extends UnitTestCase
{
    #[Test]
    public function frameSourceAllowsTheOriginOfTheAddressOnly(): void
    {
        $policyRegistry = new PolicyRegistry();
        $subject = new PreviewFrameSources($policyRegistry);

        $subject->allowOriginOf(new Uri('https://user:secret@example.org:8443/page?type=1#section'));

        $frameSources = [];
        foreach ($this->applyMutations($policyRegistry)->get(Directive::FrameSrc)->sources as $source) {
            if (!$source instanceof UriValue) {
                continue;
            }
            $frameSources[] = (string)$source;
        }
        self::assertSame(['https://example.org:8443'], $frameSources);
    }

    #[Test]
    public function frameSourceAllowsOtherPagesOfTheSameOrigin(): void
    {
        $policyRegistry = new PolicyRegistry();
        $subject = new PreviewFrameSources($policyRegistry);

        $subject->allowOriginOf(new Uri('https://example.org/page?type=1'));

        $policy = $this->applyMutations($policyRegistry);
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.org/another-page')));
        self::assertFalse($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.com/')));
    }

    #[Test]
    public function relativeAddressAddsNoFrameSource(): void
    {
        $policyRegistry = new PolicyRegistry();
        $subject = new PreviewFrameSources($policyRegistry);

        $subject->allowOriginOf(new Uri('/page?type=1'));

        self::assertFalse($policyRegistry->hasMutationCollections());
    }

    #[Test]
    public function allHostsOfThePreviewAreFrameSources(): void
    {
        $policyRegistry = new PolicyRegistry();
        $subject = new PreviewFrameSources($policyRegistry);

        $subject->allowHosts(new PreviewHosts([
            new PreviewBase('first', new Uri('https://first.example/')),
            new PreviewBase('second', new Uri('https://second.example:8443/en/')),
        ]));

        $policy = $this->applyMutations($policyRegistry);
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://first.example/page')));
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://second.example:8443/page')));
        self::assertFalse($policy->coversDirective(Directive::FrameSrc, new UriValue('https://third.example/')));
    }

    #[Test]
    public function previewWithoutHostsAddsNoFrameSource(): void
    {
        $policyRegistry = new PolicyRegistry();
        $subject = new PreviewFrameSources($policyRegistry);

        $subject->allowHosts(new PreviewHosts([]));

        self::assertFalse($policyRegistry->hasMutationCollections());
    }

    private function applyMutations(PolicyRegistry $policyRegistry): Policy
    {
        $policy = new Policy();
        $policy = $policy->set(Directive::FrameSrc, SourceKeyword::self);
        foreach ($policyRegistry->getMutationCollections() as $mutationCollection) {
            $policy = $policy->mutate($mutationCollection);
        }
        return $policy;
    }
}
