<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;

/**
 * Разбор порогов последствий увечья из спеки состояния `maim`.
 */
final class MaimThresholdsSpec
{
    /**
     * Пороги из документа. Нет поля — умолчания движка.
     *
     * @param array<string|int, mixed> $document Документ спеки.
     *
     * @return MaimThresholds Пороги.
     */
    public static function fromDocument(array $document): MaimThresholds
    {
        $row = SpecShape::object($document, 'maim_thresholds');
        if ($row === null) {
            return MaimThresholds::defaults();
        }

        $defaults = MaimThresholds::defaults();

        return new MaimThresholds(
            SpecShape::intOr($row, MaimThresholds::LETHAL_SIXES, $defaults->getLethalSixes()),
            SpecShape::intOr($row, MaimThresholds::PERMANENT_SIXES, $defaults->getPermanentSixes()),
            SpecShape::intOr($row, MaimThresholds::PERMANENT_FIVES, $defaults->getPermanentFives()),
            SpecShape::intOr($row, MaimThresholds::DISFIGURING_SIXES, $defaults->getDisfiguringSixes()),
            SpecShape::intOr($row, MaimThresholds::DISFIGURING_FOURS, $defaults->getDisfiguringFours()),
            SpecShape::optionalInt($row, MaimThresholds::LETHAL_FAILURE),
        );
    }
}
