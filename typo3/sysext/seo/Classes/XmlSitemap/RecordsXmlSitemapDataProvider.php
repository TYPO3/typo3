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

namespace TYPO3\CMS\Seo\XmlSitemap;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Schema\Capability\FieldCapability;
use TYPO3\CMS\Core\Schema\Capability\LanguageAwareSchemaCapability;
use TYPO3\CMS\Core\Schema\Capability\SystemInternalFieldCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Seo\XmlSitemap\Exception\MissingConfigurationException;

/**
 * XmlSiteDataProvider will provide information for the XML sitemap for a specific database table
 * @internal this class is not part of TYPO3's Core API.
 */
class RecordsXmlSitemapDataProvider extends AbstractXmlSitemapDataProvider
{
    private TcaSchemaFactory $tcaSchemaFactory;

    public function __construct(ServerRequestInterface $request, string $key, array $config = [], ?ContentObjectRenderer $cObj = null)
    {
        parent::__construct($request, $key, $config, $cObj);
        $this->tcaSchemaFactory = GeneralUtility::makeInstance(TcaSchemaFactory::class);
        $this->generateItems();
    }

    /**
     * @throws MissingConfigurationException
     */
    public function generateItems(): void
    {
        $table = $this->config['table'];
        if (!$this->tcaSchemaFactory->has($table)) {
            throw new MissingConfigurationException(
                'No configuration found for sitemap ' . $this->getKey(),
                1535576053
            );
        }
        $schema = $this->tcaSchemaFactory->get($table);

        $pids = !empty($this->config['pid']) ? GeneralUtility::intExplode(',', (string)$this->config['pid']) : [];
        $lastModifiedField = $this->config['lastModifiedField'] ?? 'tstamp';
        $sortField = $this->config['sortField'] ?? 'sorting';

        $changeFreqField = $schema->hasField($this->config['changeFreqField'] ?? '') ? $this->config['changeFreqField'] : '';
        $priorityField = $schema->hasField($this->config['priorityField'] ?? '') ? $this->config['priorityField'] : '';

        $selectFields = GeneralUtility::trimExplode(',', (string)($this->config['selectFields'] ?? ''), true);
        if ($selectFields === [] || in_array('*', $selectFields, true)) {
            // MySQL and MariaDB reject an unqualified "*" next to other fields
            $selectFields = ['*'];
        } else {
            $selectFields = array_values(array_unique(array_merge(
                $this->getMandatoryFields($schema, $lastModifiedField, $changeFreqField, $priorityField),
                $selectFields
            )));
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable($table);

        $constraints = [];

        if ($schema->isLanguageAware()) {
            /** @var LanguageAwareSchemaCapability $languageCapability */
            $languageCapability = $schema->getCapability(TcaSchemaCapability::Language);
            $constraints[] = $queryBuilder->expr()->in(
                $languageCapability->getLanguageField()->getName(),
                [
                    LanguageMarker::ALL_LANGUAGES,
                    $this->getLanguageId(),  // Current language
                ]
            );
        }

        if (!empty($pids)) {
            $recursiveLevel = isset($this->config['recursive']) ? (int)$this->config['recursive'] : 0;
            $pids = GeneralUtility::makeInstance(PageRepository::class)->getPageIdsRecursive($pids, $recursiveLevel);
            $constraints[] = $queryBuilder->expr()->in('pid', $pids);
        }

        if (!empty($this->config['additionalWhere'])) {
            $constraints[] = QueryHelper::quoteDatabaseIdentifiers($queryBuilder->getConnection(), QueryHelper::stripLogicalOperatorPrefix($this->config['additionalWhere']));
        }

        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        $queryBuilder->select(...$selectFields)
            ->from($table);

        if (!empty($constraints)) {
            $queryBuilder->where(
                ...$constraints
            );
        }

        $rows = $queryBuilder->orderBy($sortField)
            ->executeQuery()
            ->fetchAllAssociative();

        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        foreach ($rows as $row) {
            $pageRepository->versionOL($table, $row, true);
            if (!is_array($row)) {
                continue;
            }
            $item = [
                'data' => $row,
                'lastMod' => (int)$row[$lastModifiedField],
            ];
            if (!empty($changeFreqField)) {
                $item['changefreq'] = $row[$changeFreqField];
            }
            $item['priority'] = !empty($priorityField) ? $row[$priorityField] : 0.5;
            $this->items[] = $item;
        }
    }

    /**
     * Fields the sitemap generation relies on. They are always selected, even if they are
     * missing in a "selectFields" configuration, to not end up with broken sitemap entries.
     */
    protected function getMandatoryFields(TcaSchema $schema, string $lastModifiedField, string $changeFreqField, string $priorityField): array
    {
        $fields = ['uid', 'pid'];

        if ($schema->isLanguageAware()) {
            /** @var LanguageAwareSchemaCapability $languageCapability */
            $languageCapability = $schema->getCapability(TcaSchemaCapability::Language);
            $fields[] = $languageCapability->getLanguageField()->getName();
            $fields[] = $languageCapability->getTranslationOriginPointerField()->getName();
        }

        if ($schema->isWorkspaceAware()) {
            array_push($fields, 't3ver_oid', 't3ver_state');
        }

        foreach (TcaSchemaCapability::getSystemCapabilities() as $capability) {
            if ($capability === TcaSchemaCapability::InternalDescription || !$schema->hasCapability($capability)) {
                continue;
            }
            /** @var FieldCapability|SystemInternalFieldCapability $capabilityInstance */
            $capabilityInstance = $schema->getCapability($capability);
            $fields[] = $capabilityInstance->getFieldName();
        }

        foreach ([$lastModifiedField, $changeFreqField, $priorityField] as $field) {
            if ($field !== '') {
                $fields[] = $field;
            }
        }

        if (is_array($this->config['url']['fieldToParameterMap'] ?? null)) {
            foreach (array_keys($this->config['url']['fieldToParameterMap']) as $field) {
                $fields[] = (string)$field;
            }
        }

        return $fields;
    }

    protected function defineUrl(array $data): array
    {
        $pageId = $this->request->getAttribute('frontend.page.information')->getId();
        $pageId = $this->config['url']['pageId'] ?? $pageId;
        $additionalParams = $this->getUrlFieldParameterMap($data['data']);
        $additionalParams = $this->getUrlAdditionalParams($additionalParams);
        $data['loc'] = $this->cObj->createUrl([
            'parameter' => $pageId,
            'queryParameters' => $additionalParams,
            'forceAbsoluteUrl' => 1,
        ]);

        return $data;
    }

    protected function getUrlFieldParameterMap(array $data): array
    {
        $additionalParams = [];
        if (!empty($this->config['url']['fieldToParameterMap'])
            && is_array($this->config['url']['fieldToParameterMap'])) {
            foreach ($this->config['url']['fieldToParameterMap'] as $field => $urlPart) {
                $paramValue = $data[$field];
                parse_str($urlPart . '=' . urlencode((string)$paramValue), $nested);
                $additionalParams = array_replace_recursive($additionalParams, $nested);
            }
        }
        return $additionalParams;
    }

    protected function getUrlAdditionalParams(array $additionalParams): array
    {
        if (!empty($this->config['url']['additionalGetParameters'])
            && is_array($this->config['url']['additionalGetParameters'])) {
            $additionalParams = array_replace_recursive($additionalParams, $this->config['url']['additionalGetParameters']);
        }
        return $additionalParams;
    }

    protected function getLanguageId(): int
    {
        $context = GeneralUtility::makeInstance(Context::class);
        return (int)$context->getPropertyFromAspect('language', 'id');
    }
}
