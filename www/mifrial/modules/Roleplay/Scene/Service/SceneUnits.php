<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Перевод единиц сцены в ипари и обратно.
 *
 * Единица сцены — целое число; ипари — размерное число `{base|size}`.
 * Разрешение локации обязано быть степенью двойки, иначе точный перевод
 * в размерное число невозможен. Поведение повторяет Vue-`SceneUnits`.
 */
final class SceneUnits
{
    /**
     * Высота тела по умолчанию, ипари: без роста листа и без геометрии набора.
     */
    public const BODY_HEIGHT_IPARI = 1.2;

    /**
     * Высота тела в единицах сцены.
     *
     * @param int $resolution Разрешение локации.
     *
     * @return int Единицы сцены.
     */
    public function bodyHeight(int $resolution): int
    {
        return max(1, (int) round(max(1, $resolution) * self::BODY_HEIGHT_IPARI));
    }

    /**
     * Единицы сцены → размерное число ипари.
     *
     * @param int $units Единицы сцены.
     * @param int $resolution Разрешение локации.
     *
     * @return DimensionalNumber Размерное число.
     */
    public function toIpari(int $units, int $resolution): DimensionalNumber
    {
        $base = $units;
        $size = -$this->exponent($resolution);
        if ($base === 0) {
            return new DimensionalNumber(0, 0);
        }

        while ($size < 0 && $base % 2 === 0) {
            $base = intdiv($base, 2);
            $size += 1;
        }

        return new DimensionalNumber($base, $size);
    }

    /**
     * Размерное число ипари → единицы сцены с округлением.
     *
     * @param DimensionalNumber $value Размерное число.
     * @param int $resolution Разрешение локации.
     *
     * @return int Единицы сцены.
     */
    public function fromIpari(DimensionalNumber $value, int $resolution): int
    {
        $exponent = $value->getSize() + $this->exponent($resolution);
        $base = $value->getBase();
        if ($exponent >= 0) {
            return $base * (2 ** $exponent);
        }

        return (int) floor($base / (2 ** -$exponent) + 0.5);
    }

    /**
     * Размерное число в виде `{base|size}`; при size = 0 — просто число.
     *
     * @param DimensionalNumber $value Размерное число.
     *
     * @return string Текст.
     */
    public function format(DimensionalNumber $value): string
    {
        if ($value->getSize() === 0) {
            return (string) $value->getBase();
        }

        return '{' . $value->getBase() . '|' . $value->getSize() . '}';
    }

    /**
     * Единицы сцены в виде ипари.
     *
     * @param int $units Единицы сцены.
     * @param int $resolution Разрешение локации.
     *
     * @return string Текст ипари.
     */
    public function formatUnits(int $units, int $resolution): string
    {
        return $this->format($this->toIpari($units, $resolution));
    }

    /**
     * Разбор `40` или `{1|-1}`.
     *
     * @param string $text Текст.
     *
     * @return DimensionalNumber|null Размерное число или null.
     */
    public function parse(string $text): ?DimensionalNumber
    {
        $normalized = trim($text);
        if (preg_match('/^\{\s*(-?\d+)\s*\|\s*(-?\d+)\s*\}$/', $normalized, $pair) === 1) {
            $base = (int) $pair[1];
            $size = (int) $pair[2];

            return $base < 0 ? null : new DimensionalNumber($base, $size);
        }

        if (preg_match('/^\d+$/', $normalized) === 1) {
            return new DimensionalNumber((int) $normalized, 0);
        }

        return null;
    }

    /**
     * Текст в единицах сцены; неверный формат — null.
     *
     * @param string $text Текст.
     * @param int $resolution Разрешение локации.
     *
     * @return int|null Единицы сцены или null.
     */
    public function unitsFromText(string $text, int $resolution): ?int
    {
        $parsed = $this->parse($text);

        return $parsed === null ? null : $this->fromIpari($parsed, $resolution);
    }

    /**
     * Разрешение — степень двойки.
     *
     * @param int $resolution Разрешение локации.
     *
     * @return bool true, если степень двойки.
     */
    public function isPowerOfTwo(int $resolution): bool
    {
        return $resolution > 0 && ($resolution & ($resolution - 1)) === 0;
    }

    /**
     * Показатель степени двойки у разрешения.
     *
     * @param int $resolution Разрешение локации.
     *
     * @return int Показатель.
     */
    private function exponent(int $resolution): int
    {
        return (int) round(log($resolution, 2));
    }
}
