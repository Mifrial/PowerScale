<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Размер площади заклинания из источника `area.size`.
 *
 * Поддержаны мощь, контроль и активационный параметр. Неизвестный источник
 * возвращает null: вызывающий решает, отказать или оставить ручной путь.
 */
final class GameSpellAreaSize
{
    /**
     * Размер площади каста.
     *
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     *
     * @return DimensionalNumber|null Размер или null, если источник не поддержан.
     */
    public function resolve(GameSpellCastPrepared $prepared): ?DimensionalNumber
    {
        $area = $prepared->spell->getSpell()->getArea();
        if ($area === null) {
            return null;
        }

        $source = $area->getSize();
        if ($source->getFrom() === 'power') {
            return $prepared->spellPower;
        }

        if ($source->getFrom() === 'control') {
            return $prepared->requiredControl;
        }

        if ($source->getFrom() !== 'parameter') {
            return null;
        }

        $code = $source->getParameterCode();
        if ($code === null) {
            return null;
        }

        return $this->parameter($prepared->parameters[$code] ?? null);
    }

    /**
     * Значение параметра как размерное число.
     *
     * @param int|array{base: int, size: int}|null $value Значение.
     *
     * @return DimensionalNumber|null Пара или null.
     */
    private function parameter(int|array|null $value): ?DimensionalNumber
    {
        if (is_int($value)) {
            return new DimensionalNumber($value, 0);
        }

        if ($value === null) {
            return null;
        }

        return new DimensionalNumber($value['base'], $value['size']);
    }
}
