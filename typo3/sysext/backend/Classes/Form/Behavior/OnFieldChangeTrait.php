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

namespace TYPO3\CMS\Backend\Form\Behavior;

use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

trait OnFieldChangeTrait
{
    /**
     * @param OnFieldChangeInterface[] $items `fieldChangeFunc` items
     * @return array<int, array>
     */
    protected function getOnFieldChangeItems(array $items): array
    {
        if ($items === []) {
            return [];
        }
        return array_map(
            static function (OnFieldChangeInterface $item): array {
                return $item->toArray();
            },
            array_values($items)
        );
    }

    /**
     * @param string $event target client event, either `change` or `click`
     * @param list<OnFieldChangeInterface> $items `fieldChangeFunc` items
     * @return array<string, string> HTML attrs, not encoded - consumers MUST encode with `htmlspecialchars`
     */
    protected function getOnFieldChangeAttrs(string $event, array $items): array
    {
        if ($items === []) {
            return [];
        }
        $onFieldChangeItems = $this->getOnFieldChangeItems($items);
        return [
            'data-formengine-field-change-event' => $event,
            'data-formengine-field-change-items' => GeneralUtility::jsonEncodeForHtmlAttribute($onFieldChangeItems, false),
        ];
    }

    /**
     * Attributes for containers of child records (inline, file), processed when children are added or removed.
     * The container maintains the value of its field itself, so `UpdateValueOnFieldChange` items are skipped.
     *
     * @param list<OnFieldChangeInterface> $items `fieldChangeFunc` items
     * @return array<string, string> HTML attrs, not encoded - consumers MUST encode with `htmlspecialchars`
     */
    protected function getOnChildrenChangeAttrs(array $items): array
    {
        $items = array_filter(
            $items,
            static fn(OnFieldChangeInterface $item): bool => !$item instanceof UpdateValueOnFieldChange
        );
        if ($items === []) {
            return [];
        }
        return [
            'data-formengine-on-field-change' => GeneralUtility::jsonEncodeForHtmlAttribute($this->getOnFieldChangeItems($items), false),
        ];
    }

    /**
     * Forwards URL query params for `LinkBrowserController`
     * @param list<OnFieldChangeInterface> $items `fieldChangeFunc` items
     * @return array{fieldChangeFunc: string, fieldChangeFuncHash: string} relevant URL query params for `LinkBrowserController`, items are JSON-encoded to keep their value types
     */
    protected function forwardOnFieldChangeQueryParams(array $items): array
    {
        $func = json_encode($this->getOnFieldChangeItems($items), JSON_THROW_ON_ERROR);
        $hashService = GeneralUtility::makeInstance(HashService::class);
        return [
            'fieldChangeFunc' => $func,
            'fieldChangeFuncHash' => $hashService->hmac($func, 'backend-link-browser'),
        ];
    }
}
