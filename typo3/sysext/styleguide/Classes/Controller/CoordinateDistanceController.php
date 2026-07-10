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

namespace TYPO3\CMS\Styleguide\Controller;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Styleguide\Service\CoordinateDistanceCalculator;

/**
 * Frontend demo plugins of the TCA type "coordinate": shows the "living place"
 * and the "work place" of a content element and the distance between both.
 *
 * The plugin "CoordinateDistanceFlexForm" reads both places from FlexForm
 * settings, the plugin "CoordinateDistanceTca" from type=coordinate columns
 * of tt_content via the record API.
 *
 * @internal
 */
final class CoordinateDistanceController extends ActionController
{
    /**
     * Commutes up to this distance in kilometers are considered short
     */
    private const float SHORT_COMMUTE = 25.0;

    public function __construct(
        private readonly CoordinateDistanceCalculator $calculator,
        private readonly RecordFactory $recordFactory,
    ) {}

    public function flexFormAction(): ResponseInterface
    {
        $this->assignPlaces(
            'flexForm',
            Coordinate::tryFrom($this->settings['livingPlace'] ?? null),
            Coordinate::tryFrom($this->settings['workPlace'] ?? null),
        );
        return $this->htmlResponse();
    }

    public function tcaAction(): ResponseInterface
    {
        $contentObject = $this->request->getAttribute('currentContentObject');
        $record = $this->recordFactory->createResolvedRecordFromDatabaseRow(
            'tt_content',
            $contentObject instanceof ContentObjectRenderer ? $contentObject->data : []
        );
        $this->assignPlaces(
            'tca',
            $record->has('tx_styleguide_living_place') ? $record->get('tx_styleguide_living_place') : null,
            $record->has('tx_styleguide_work_place') ? $record->get('tx_styleguide_work_place') : null,
        );
        return $this->htmlResponse();
    }

    private function assignPlaces(string $source, ?Coordinate $livingPlace, ?Coordinate $workPlace): void
    {
        $distance = null;
        if ($livingPlace !== null && $workPlace !== null) {
            $kilometers = $this->calculator->getDistanceInKilometers($livingPlace, $workPlace);
            $distance = [
                'kilometers' => $kilometers,
                'miles' => $this->calculator->getDistanceInMiles($livingPlace, $workPlace),
                'commute' => $kilometers <= self::SHORT_COMMUTE ? 'short' : 'long',
            ];
        }
        $this->view->assignMultiple([
            'source' => $source,
            'places' => [
                'livingPlace' => $this->describePlace($livingPlace),
                'workPlace' => $this->describePlace($workPlace),
            ],
            'distance' => $distance,
        ]);
    }

    /**
     * @return array{coordinate: Coordinate, position: string, json: string}|null
     */
    private function describePlace(?Coordinate $coordinate): ?array
    {
        if ($coordinate === null) {
            return null;
        }
        return [
            'coordinate' => $coordinate,
            'position' => $this->calculator->formatAsGeographicPosition($coordinate),
            'json' => json_encode($coordinate, JSON_THROW_ON_ERROR),
        ];
    }
}
