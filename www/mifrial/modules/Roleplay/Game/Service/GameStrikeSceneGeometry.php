<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

/**
 * Чистая математика дистанции удара по сцене.
 *
 * Отдельно от чтения сцены: unit-тест геометрии не поднимает БД.
 */
final class GameStrikeSceneGeometry
{
    /**
     * Контактная зона: край ближе четверти ипари считается нулём.
     *
     * Ноль — нижняя граница: фигуры не могут пересечься, а сетка и мышь не
     * дают встать ровно на окружность контакта. Повторяет Vue-константу
     * `GAME_STRIKE_CONTACT_BAND`.
     */
    private const CONTACT_BAND_BASE = 1;

    private const CONTACT_BAND_SIZE = -2;

    /**
     * Длина 3D-отрезка между центрами фигур.
     *
     * @param float $dx Разница по x.
     * @param float $dy Разница по y.
     * @param float $dz Разница отметок поверхностей.
     *
     * @return float Длина.
     */
    public function length3d(float $dx, float $dy, float $dz): float
    {
        return sqrt(($dx * $dx) + ($dy * $dy) + ($dz * $dz));
    }

    /**
     * Дистанция край-край: центры минус оба радиуса.
     *
     * @param float $center Расстояние между центрами.
     * @param int $firstRadius Радиус атакующего.
     * @param int $secondRadius Радиус цели.
     *
     * @return float Дистанция, не меньше нуля.
     */
    public function edge(float $center, int $firstRadius, int $secondRadius): float
    {
        return max(0.0, $center - $firstRadius - $secondRadius);
    }

    /**
     * Округление дистанции до целых единиц сцены.
     *
     * @param float $edge Дистанция край-край.
     *
     * @return int Единицы сцены.
     */
    public function units(float $edge): int
    {
        return (int) round($edge);
    }

    /**
     * Единицы дистанции удара с контактной зоной.
     *
     * @param float $edge Дистанция край-край.
     * @param int $resolution Разрешение локации.
     *
     * @return int Единицы сцены; край ближе контактной зоны даёт ноль.
     */
    public function strikeUnits(float $edge, int $resolution): int
    {
        $units = $this->units($edge);
        if ($units < $this->contactBandUnits($resolution)) {
            return 0;
        }

        return $units;
    }

    /**
     * Дистанция в форме условий удара.
     *
     * @param int $units Единицы сцены.
     * @param int $resolution Разрешение сцены.
     *
     * @return array<string, mixed> Дистанция `ipari/literal`.
     */
    public function distanceValue(int $units, int $resolution): array
    {
        $value = (new SceneUnits())->toIpari($units, $resolution);

        return [
            'type' => 'ipari',
            'value' => [
                'type' => 'literal',
                'value' => ['base' => $value->getBase(), 'size' => $value->getSize()],
            ],
        ];
    }

    /**
     * Контактная зона в единицах сцены.
     *
     * @param int $resolution Разрешение локации.
     *
     * @return int Единицы сцены.
     */
    private function contactBandUnits(int $resolution): int
    {
        return max(
            1,
            (new SceneUnits())->fromIpari(
                new DimensionalNumber(self::CONTACT_BAND_BASE, self::CONTACT_BAND_SIZE),
                $resolution,
            ),
        );
    }
}
