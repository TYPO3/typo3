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

namespace TYPO3\CMS\Linkvalidator\Linktype;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Linkvalidator\LinkAnalyzer;

/**
 * This class checks internal links (links to database records), but only links to pages.
 * Links to content elements are record links, see RecordLinktype.
 *
 * The actual format of the link is irrelevant, checked is the result returned by the configured softref parsers, but
 * typically, the link target look like this:
 *
 * - t3://page?uid=123
 * - t3://page?uid=123&_language=1
 * - t3://page?uid=123#c43 (the fragment is not checked)
 *
 * @todo Makes sense to rename this to PageLinktype for more clarity
 */
class InternalLinktype extends AbstractLinktype
{
    /**
     * @var string
     */
    public const DELETED = 'deleted';

    /**
     * @var string
     */
    public const HIDDEN = 'hidden';

    /**
     * @var string
     */
    public const NOTEXISTING = 'notExisting';

    /**
     * Result of the check, if the current page uid is valid or not
     *
     * @var bool
     */
    protected $responsePage = true;

    protected string $identifier = 'db';

    /**
     * Type fetching method, based on the type that softRefParserObj returns.
     *
     * @param array $value Reference properties
     * @param string $type Current type
     * @param string $key Validator hook name
     * @return string Fetched type
     */
    public function fetchType(array $value, string $type, string $key): string
    {
        [$table] = explode(':', $value['recordRef'] ?? '');
        if (($value['type'] ?? false) === $key && $table === 'pages') {
            $type = 'db';
        }
        return $type;
    }

    /**
     * Checks a given URL + /path/filename.ext for validity
     *
     * @param string $url Url to check as page-id
     * @param array $softRefEntry The soft reference entry which builds the context of that url
     * @param \TYPO3\CMS\Linkvalidator\LinkAnalyzer $reference Parent instance
     * @return bool TRUE on success or FALSE on error
     */
    public function checkLink(string $url, array $softRefEntry, LinkAnalyzer $reference): bool
    {
        // Might already contain values - empty it
        $this->errorParams = [];
        [$table] = explode(':', $softRefEntry['substr']['recordRef']);
        if ($table !== 'pages') {
            return true;
        }
        return $this->checkPage((int)$url);
    }

    /**
     * Checks a given page uid for validity
     *
     * @param int $page Page uid to check
     * @return bool TRUE on success or FALSE on error
     */
    protected function checkPage($page)
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('uid', 'title', 'deleted', 'hidden', 'starttime', 'endtime')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter($page, Connection::PARAM_INT)
                )
            )
            ->executeQuery()
            ->fetchAssociative();
        $this->responsePage = true;
        if ($row) {
            if ($row['deleted'] == '1') {
                $this->errorParams['errorType']['page'] = self::DELETED;
                $this->errorParams['page']['title'] = $row['title'];
                $this->errorParams['page']['uid'] = $row['uid'];
                $this->responsePage = false;
            } elseif ($this->isHidden($row)) {
                $this->errorParams['errorType']['page'] = self::HIDDEN;
                $this->errorParams['page']['title'] = $row['title'];
                $this->errorParams['page']['uid'] = $row['uid'];
                $this->responsePage = false;
            } elseif ($hidingPage = $this->getPageHidingSubpages((int)$row['uid'])) {
                $this->errorParams['errorType']['page'] = self::HIDDEN;
                $this->errorParams['page']['title'] = $row['title'];
                $this->errorParams['page']['uid'] = $row['uid'];
                $this->errorParams['page']['hiddenBy']['title'] = $hidingPage['title'];
                $this->errorParams['page']['hiddenBy']['uid'] = $hidingPage['uid'];
                $this->responsePage = false;
            }
        } else {
            $this->errorParams['errorType']['page'] = self::NOTEXISTING;
            $this->errorParams['page']['uid'] = (int)$page;
            $this->responsePage = false;
        }
        return $this->responsePage;
    }

    /**
     * A page is not visible in the frontend while it is hidden or outside its start and end time
     */
    protected function isHidden(array $page): bool
    {
        return $page['hidden'] == '1'
            || $GLOBALS['EXEC_TIME'] < (int)$page['starttime']
            || $page['endtime'] && (int)$page['endtime'] < $GLOBALS['EXEC_TIME'];
    }

    /**
     * A page with "extendToSubpages" also hides all pages below it, the closest one is returned
     */
    protected function getPageHidingSubpages(int $pageId): ?array
    {
        foreach (GeneralUtility::makeInstance(PageAncestryResolver::class)->resolve($pageId, 0) as $page) {
            $record = $page->getRawRecord()->toArray();
            if ($page->getUid() !== $pageId && $record['extendToSubpages'] && $this->isHidden($record)) {
                return $record;
            }
        }
        return null;
    }

    /**
     * Generates the localized error message from the error params saved from the parsing
     *
     * @param array $errorParams All parameters needed for the rendering of the error message
     * @return string Validation error message
     */
    public function getErrorMessage(array $errorParams): string
    {
        $lang = $this->getLanguageService();
        $errorType = $errorParams['errorType'] ?? '';
        if ($errorType === '') {
            return $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.noinformation');
        }

        $errorPage = null;
        if (is_array($errorParams['page'] ?? false)) {
            switch ($errorType['page']) {
                case self::DELETED:
                    $errorPage = str_replace(
                        [
                            '###title###',
                            '###uid###',
                        ],
                        [
                            $errorParams['page']['title'],
                            (string)$errorParams['page']['uid'],
                        ],
                        $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.pagedeleted')
                    );
                    break;
                case self::HIDDEN:
                    if (is_array($errorParams['page']['hiddenBy'] ?? false)) {
                        $errorPage = str_replace(
                            [
                                '###title###',
                                '###uid###',
                                '###hiddenByTitle###',
                                '###hiddenByUid###',
                            ],
                            [
                                $errorParams['page']['title'],
                                (string)$errorParams['page']['uid'],
                                $errorParams['page']['hiddenBy']['title'],
                                (string)$errorParams['page']['hiddenBy']['uid'],
                            ],
                            $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.pagenotvisiblebyparent')
                        );
                        break;
                    }
                    $errorPage = str_replace(
                        [
                            '###title###',
                            '###uid###',
                        ],
                        [
                            $errorParams['page']['title'],
                            (string)$errorParams['page']['uid'],
                        ],
                        $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.pagenotvisible')
                    );
                    break;
                default:
                    $errorPage = str_replace(
                        '###uid###',
                        (string)$errorParams['page']['uid'],
                        $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.pagenotexisting')
                    );
            }
        }
        if (isset($errorPage)) {
            $response = $errorPage;
        } else {
            // This should not happen
            $response = $lang->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.noinformation');
        }
        return $response;
    }

    /**
     * Names the linked page by its slug and id, as the page might not be reachable
     * in the frontend at all, e.g. if it is deleted or does not exist.
     *
     * @param array $row Broken link record
     */
    public function getBrokenUrl(array $row): string
    {
        $pageId = (int)$row['url'];
        $slug = (string)(BackendUtility::getRecord('pages', $pageId, ['slug'], '', false)['slug'] ?? '');
        return ltrim($slug . ' (id=' . $pageId . ')');
    }
}
