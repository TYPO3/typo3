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

namespace TYPO3\CMS\Frontend\Typolink;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException;
use TYPO3\CMS\Core\LinkHandling\LinkResultInterface;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\PageTsConfig;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Cache\CacheLifetimeCalculator;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Event\BeforeDatabaseRecordLinkResolvedEvent;

/**
 * Builds a TypoLink to a database record
 */
readonly class DatabaseRecordLinkBuilder implements TypolinkBuilderInterface
{
    public function __construct(
        private TcaSchemaFactory $schemaFactory,
        #[Autowire(service: 'cache.runtime')]
        private FrontendInterface $runtimeCache,
        private TypoLinkCodecService $typoLinkCodecService,
        private EventDispatcherInterface $eventDispatcher,
        private PageRepository $pageRepository,
        private Features $features,
        private CacheLifetimeCalculator $cacheLifetimeCalculator,
    ) {}

    public function buildLink(
        array $linkDetails,
        array $configuration,
        ServerRequestInterface $request,
        string $linkText = '',
    ): LinkResultInterface {
        $pageTsConfig = $this->getPageTsConfig($request);
        $configurationKey = $linkDetails['identifier'] . '.';
        $typoScriptArray = $request->getAttribute('frontend.typoscript')?->getSetupArray() ?? [];
        $typoScriptLinkHandlerConfiguration = $typoScriptArray['config.']['recordLinks.'] ?? [];
        $linkHandlerConfiguration = $pageTsConfig['TCEMAIN.']['linkHandler.'] ?? [];

        if (!isset($typoScriptLinkHandlerConfiguration[$configurationKey], $linkHandlerConfiguration[$configurationKey])) {
            throw new UnableToLinkException(
                'Configuration how to link "' . $linkDetails['typoLinkParameter'] . '" was not found, so "' . $linkText . '" was not linked.',
                1490989149,
                null,
                $linkText
            );
        }
        $typoScriptConfiguration = $typoScriptLinkHandlerConfiguration[$configurationKey]['typolink.'];
        $linkHandlerConfiguration = $linkHandlerConfiguration[$configurationKey]['configuration.'];
        $databaseTable = (string)($linkHandlerConfiguration['table'] ?? '');

        $event = $this->eventDispatcher->dispatch(
            new BeforeDatabaseRecordLinkResolvedEvent(
                $linkDetails,
                $databaseTable,
                $typoScriptLinkHandlerConfiguration,
                $linkHandlerConfiguration,
                $request
            )
        );
        $queryParameters = [];
        if (!empty($linkDetails['parameters'])) {
            parse_str(ltrim((string)$linkDetails['parameters'], '?&'), $queryParameters);
        }
        $record = $event->record;
        $translation = null;
        if ($record === null) {
            if ($typoScriptLinkHandlerConfiguration[$configurationKey]['forceLink'] ?? false) {
                $record = $this->pageRepository->getRawRecord($databaseTable, (int)$linkDetails['uid']);
            } else {
                $record = $this->pageRepository->checkRecord($databaseTable, (int)$linkDetails['uid']);
                // Check the availability of the record in the language the link points to
                $languageAspect = $this->getTargetLanguageAspect($queryParameters, $typoScriptConfiguration, $configuration, $request)
                    ?? GeneralUtility::makeInstance(Context::class)->getAspect('language');
                if (is_array($record) && $this->schemaFactory->has($databaseTable)) {
                    $schema = $this->schemaFactory->get($databaseTable);
                    if ($schema->isLanguageAware()) {
                        $languageField = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField(
                        )->getName();
                        $languageIdOfRecord = $record[$languageField];
                        // If a record is already in a localized version OR if the record is set to "All Languages"
                        // we allow the generation of the link
                        if ($languageIdOfRecord === LanguageMarker::DEFAULT_LANGUAGE && $languageAspect->doOverlays()) {
                            // Records of the default language are linked if they are displayed in the current
                            // language: translated, or kept untranslated by the language mode "mixed"
                            $overlay = $this->pageRepository->getLanguageOverlay(
                                $databaseTable,
                                $record,
                                $languageAspect
                            );
                            if ($overlay === null) {
                                $record = null;
                            } elseif (isset($overlay['_LOCALIZED_UID'])) {
                                $translation = array_replace($overlay, ['uid' => (int)$overlay['_LOCALIZED_UID']]);
                            }
                        }
                    }
                }
            }
        }
        $this->addCacheTagsOfRecord($request, $databaseTable, (int)$linkDetails['uid'], $record, $translation);
        if ($record === null) {
            throw new UnableToLinkException(
                'Record not found for "' . $linkDetails['typoLinkParameter'] . '" was not found, so "' . $linkText . '" was not linked.',
                1490989659,
                null,
                $linkText
            );
        }

        // Unset the parameter part of the given TypoScript configuration while keeping
        // config that has been set in addition.
        unset($configuration['parameter.']);

        $parameterFromDb = $this->typoLinkCodecService->decode((string)($configuration['parameter'] ?? ''));
        unset($parameterFromDb['url']);
        $parameterFromTypoScript = $this->typoLinkCodecService->decode((string)($typoScriptConfiguration['parameter'] ?? ''));
        $parameter = array_replace_recursive($parameterFromTypoScript, array_filter($parameterFromDb));
        if (!empty($linkDetails['pageUid'])) {
            // The link defines the page the record is displayed on
            $parameter['url'] = 't3://page?uid=' . (int)$linkDetails['pageUid'];
            unset($typoScriptConfiguration['parameter.']);
        }
        $typoScriptConfiguration['parameter'] = $this->typoLinkCodecService->encode($parameter);

        $typoScriptConfiguration = array_replace_recursive($configuration, $typoScriptConfiguration);

        if (!empty($linkDetails['fragment'])) {
            $typoScriptConfiguration['section'] = $linkDetails['fragment'];
        }
        if (!empty($queryParameters)) {
            $typoScriptConfiguration['queryParameters'] = array_replace_recursive(
                (array)($typoScriptConfiguration['queryParameters'] ?? []),
                $queryParameters
            );
        }
        // Build the full link to the record by calling LinkFactory again ("inception")
        $localContentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $localContentObjectRenderer->setRequest($request);
        $localContentObjectRenderer->start($record, $databaseTable);
        $localContentObjectRenderer->parameters = $request->getAttribute('currentContentObject')->parameters ?? [];
        return $localContentObjectRenderer->createLink($linkText, $typoScriptConfiguration);
    }

    /**
     * Tags the page with the linked record, so it is flushed when the record changes, also if it can not be linked right now.
     * ContentObjectRenderer::start() does not cover this: it is not reached for records that
     * can not be linked, gets the record in the default language and skips the table "pages".
     */
    private function addCacheTagsOfRecord(ServerRequestInterface $request, string $table, int $uid, ?array $record, ?array $translation): void
    {
        if ($table === '' || !$this->features->isFeatureEnabled('frontend.cache.autoTagging')) {
            return;
        }
        $row = $record ?? ($this->schemaFactory->has($table) ? $this->pageRepository->getRawRecord($table, $uid) : null);
        $lifetime = is_array($row) ? $this->cacheLifetimeCalculator->calculateLifetimeForRow($table, $row) : PHP_INT_MAX;
        $cacheTags = [new CacheTag($table . '_' . $uid, $lifetime)];
        if ($translation !== null) {
            $cacheTags[] = new CacheTag(
                $table . '_' . $translation['uid'],
                min($lifetime, $this->cacheLifetimeCalculator->calculateLifetimeForRow($table, $translation))
            );
        }
        $request->getAttribute('frontend.cache.collector')?->addCacheTags(...$cacheTags);
    }

    /**
     * Returns the language aspect of the target language, if the link selects one by
     * "_language" or "L" (in this order of precedence, as done by PageLinkBuilder).
     * Returns null, if the current language applies.
     */
    protected function getTargetLanguageAspect(array $queryParameters, array $typoScriptConfiguration, array $configuration, ServerRequestInterface $request): ?LanguageAspect
    {
        // An explicitly configured "language" takes precedence over the link parameters in PageLinkBuilder
        if (isset($typoScriptConfiguration['language']) || isset($configuration['language'])) {
            return null;
        }
        $targetLanguageId = $queryParameters['_language'] ?? $queryParameters['L'] ?? null;
        if (!is_scalar($targetLanguageId)) {
            return null;
        }
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return null;
        }
        try {
            $siteLanguage = $site->getLanguageById((int)$targetLanguageId);
        } catch (\InvalidArgumentException) {
            return null;
        }
        return LanguageAspectFactory::createFromSiteLanguage($siteLanguage);
    }

    /**
     * Helper method to calculate pageTsConfig in frontend scope, we can't use BackendUtility::getPagesTSconfig() here.
     */
    protected function getPageTsConfig(ServerRequestInterface $request): array
    {
        if (!ApplicationType::fromRequest($request)->isFrontend()) {
            return [];
        }
        $pageInformation = $request->getAttribute('frontend.page.information');
        $id = $pageInformation->getId();
        $fullRootLine = $pageInformation->getRootLine();
        $pageTsConfig = $this->runtimeCache->get('pageTsConfig-' . $id);
        if ($pageTsConfig instanceof PageTsConfig) {
            return $pageTsConfig->getPageTsConfigArray();
        }
        ksort($fullRootLine);
        $site = $request->getAttribute('site') ?? new NullSite();
        $pageTsConfig = GeneralUtility::makeInstance(PageTsConfigFactory::class)->create($fullRootLine, $site);
        $this->runtimeCache->set('pageTsConfig-' . $id, $pageTsConfig);
        return $pageTsConfig->getPageTsConfigArray();
    }
}
