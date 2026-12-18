<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestStarting;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;

/**
 * Общий поиск объявления зоны манифеста с fallback для устаревших зон.
 */
final class CardTableZoneResolver
{
    /**
     * Создаёт резолвер.
     *
     * @param CardTableRules $rules Правила стола.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRules $rules,
    ) {
    }

    /**
     * Объявление зоны по текущему манифесту.
     *
     * @param CardTableRecord $table Стол.
     * @param CardZoneRecord $zone Зона.
     *
     * @return ManifestZone Объявление.
     */
    public function requireManifestZone(CardTableRecord $table, CardZoneRecord $zone): ManifestZone
    {
        $record = $this->rules->getManifestRecord($table->getRuleset());
        $mode = $this->rules->findMode($record->getManifest(), $table->getMode());
        $found = $mode === null ? null : $this->rules->findZone($mode, $zone->getCode());
        if ($found instanceof ManifestZone) {
            return $found;
        }

        $scope = $zone->getSeatId() === null ? ZoneScope::TABLE : ZoneScope::SEAT;

        return new ManifestZone(
            $zone->getCode(),
            $zone->getCode(),
            $scope,
            ZoneKind::STORAGE,
            ZoneVisibility::PRIVATE,
            true,
            false,
            false,
            new ManifestStarting(StartingSource::NONE),
        );
    }
}
