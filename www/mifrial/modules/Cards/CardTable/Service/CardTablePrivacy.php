<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;

/**
 * Общее правило приватности личной зоны для снапшота и SSE-кадра.
 */
final class CardTablePrivacy
{
    /**
     * Скрыта ли зона целиком для актора.
     *
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone|null $manifestZone Объявление зоны.
     * @param int|null $mySeatId Стул актора.
     *
     * @return bool Признак.
     */
    public function isPrivateZone(CardZoneRecord $zone, ?ManifestZone $manifestZone, ?int $mySeatId): bool
    {
        if ($zone->getSeatId() === null || $zone->getSeatId() === $mySeatId) {
            return false;
        }

        $isHand = $manifestZone?->getKind() === ZoneKind::HAND;
        $visibility = $manifestZone?->getVisibility() ?? ZoneVisibility::PRIVATE;

        return $isHand || $visibility === ZoneVisibility::PRIVATE;
    }
}
