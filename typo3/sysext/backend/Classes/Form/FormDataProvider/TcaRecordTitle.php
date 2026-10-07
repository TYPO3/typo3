<?php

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

namespace TYPO3\CMS\Backend\Form\FormDataProvider;

use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Backend\Record\RecordValueRenderer;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Determine the title of a record and write it to $result['recordTitle'].
 *
 * The title is resolved by the RecordValueRenderer from the unprocessed
 * record values, as by BackendUtility::getRecordTitle(). Only the FormEngine
 * specific "formattedLabel_userFunc" receives the databaseRow of FormEngine.
 */
class TcaRecordTitle implements FormDataProviderInterface
{
    public function __construct(
        private readonly RecordValueRenderer $recordValueRenderer,
    ) {}

    /**
     * Enrich the processed record information with the resolved title
     *
     * @param array $result Incoming result array
     * @return array Modified array
     */
    public function addData(array $result)
    {
        $schema = $result['tcaSchemata']->get($result['tableName']);
        if (!$schema->hasCapability(TcaSchemaCapability::Label)) {
            throw new \UnexpectedValueException(
                'TCA of table ' . $result['tableName'] . ' misses required [\'ctrl\'][\'label\'] definition.',
                1443706103
            );
        }
        if (!($result['rawRecord'] ?? null) instanceof RecordInterface) {
            throw new \UnexpectedValueException(
                'The record title of table ' . $result['tableName'] . ' requires the raw record, provided by the data provider ' . DatabaseRawRecord::class . '.',
                1791451388
            );
        }

        if ($result['isInlineChild'] && isset($result['processedTca']['ctrl']['formattedLabel_userFunc'])) {
            // inline child with formatted user func is first
            $parameters = [
                'table' => $result['tableName'],
                'row' => $result['databaseRow'],
                'title' => '',
                'isOnSymmetricSide' => $result['isOnSymmetricSide'],
                'options' => $result['processedTca']['ctrl']['formattedLabel_userFunc_options'] ?? [],
                'parent' => [
                    'uid' => $result['databaseRow']['uid'],
                    'config' => $result['inlineParentConfig'],
                ],
            ];
            // callUserFunction requires a third parameter, but we don't want to give $this as reference!
            $null = null;
            GeneralUtility::callUserFunction($result['processedTca']['ctrl']['formattedLabel_userFunc'], $parameters, $null);
            $result['recordTitle'] = $parameters['title'];
        } elseif ($result['isInlineChild'] && (isset($result['inlineParentConfig']['foreign_label'])
                || isset($result['inlineParentConfig']['symmetric_label']))
        ) {
            // inline child with foreign label or symmetric inline child with symmetric_label
            $fieldName = $result['isOnSymmetricSide']
                ? $result['inlineParentConfig']['symmetric_label']
                : $result['inlineParentConfig']['foreign_label'];
            $result['recordTitle'] = $this->recordValueRenderer->getProcessedTitleForRecordField($result['rawRecord'], $fieldName, $schema, $this->getRelatedRecords($result));
        } else {
            $result['recordTitle'] = $this->recordValueRenderer->getProcessedTitleForRecord($result['rawRecord'], $schema, [], $this->getRelatedRecords($result));
        }

        return $result;
    }

    /**
     * Collects the related records, which have already been fetched by TcaSelectItems and TcaGroup.
     *
     * @return array<string, array<int, array>> Rows by table and uid
     */
    private function getRelatedRecords(array $result): array
    {
        $relatedRecords = $result['relatedRecords'] ?? [];
        foreach ($result['processedTca']['columns'] ?? [] as $fieldName => $fieldConfiguration) {
            if (($fieldConfiguration['config']['type'] ?? '') !== 'group' || !is_array($result['databaseRow'][$fieldName] ?? null)) {
                continue;
            }
            foreach ($result['databaseRow'][$fieldName] as $item) {
                if (isset($item['table'], $item['uid']) && is_array($item['row'] ?? null)) {
                    $relatedRecords[$item['table']][(int)$item['uid']] = $item['row'];
                }
            }
        }
        return $relatedRecords;
    }
}
