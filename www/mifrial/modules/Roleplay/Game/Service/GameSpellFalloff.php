<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamage;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Снижение урона заклинания по дистанции в ипари.
 *
 * Одна формула на первый удар и на прыжки цепи: снижение читается из
 * карточки урона, минимум — из карточки урона.
 */
final class GameSpellFalloff
{
    /**
     * Снижает урон на размер за каждый ипари сверх бесплатных.
     *
     * Дистанция точная: `2.0` бесплатно при `free = 2`, `2.01` уже даёт
     * первый размер, `3.0` — один, `3.01` — два. Поэтому `extra` считается
     * по порогам `free + 1`, `free + 2`, … как `ceil(distance) - free`,
     * а не по обрезанному `floor`.
     *
     * @param CharacteristicNumber $amount Урон до снижения.
     * @param SpellDamage $damage Карточка урона.
     * @param DimensionalNumber $distance Дистанция в ипари.
     *
     * @return CharacteristicNumber|null Урон или null ниже минимума карточки.
     */
    public function apply(
        CharacteristicNumber $amount,
        SpellDamage $damage,
        DimensionalNumber $distance,
    ): ?CharacteristicNumber {
        $free = $damage->getFreeIpari();
        $perExtra = $damage->getSizePerExtraIpari();
        if ($free === null || $perExtra === null) {
            return $amount;
        }

        $extra = $this->extraIpari($distance, $free);
        $reduced = $extra === 0
            ? $amount
            : $amount->modify(-CharacteristicNumber::BASE_STEP * $extra * $perExtra);
        $min = $damage->getMin();
        if ($min instanceof DimensionalNumber && $reduced->characteristicDiffTo($min) < 0) {
            return null;
        }

        return $reduced;
    }

    /**
     * Число пройденных порогов сверх бесплатных ипари.
     *
     * @param DimensionalNumber $distance Дистанция.
     * @param int $free Бесплатные ипари.
     *
     * @return int Неотрицательное число порогов.
     */
    private function extraIpari(DimensionalNumber $distance, int $free): int
    {
        $floor = $distance->toInteger();
        $ceil = $distance->compare(new DimensionalNumber($floor, 0)) > 0 ? $floor + 1 : $floor;

        return max(0, $ceil - $free);
    }
}
