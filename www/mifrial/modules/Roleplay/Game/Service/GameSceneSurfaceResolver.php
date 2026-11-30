<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;

/**
 * Уровни поверхностей под точкой поля.
 *
 * Ноль — пол (вода даёт отрицательную отметку), дальше идут настилы и
 * проходимая крыша в порядке возрастания отметки. Порядок уровней вычисляется
 * из геометрии, поэтому клиент и сервер должны считать его одинаково.
 */
final class GameSceneSurfaceResolver
{
    /** Опоры, которые являются поверхностью для фигуры. */
    private const DECK_KINDS = ['bridge', 'ramp', 'stairs'];

    /**
     * Создаёт решатель.
     *
     * @param SceneGeometry $geometry Плоская геометрия.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneGeometry $geometry,
    ) {
    }

    /**
     * Отметка поверхности запрошенного уровня или null, если уровня нет.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень.
     *
     * @return int|null Отметка.
     */
    public function elevationAt(array $elements, int $x, int $y, int $surfaceLevel): ?int
    {
        $ground = $this->groundElevation($elements, $x, $y);
        if ($surfaceLevel === 0) {
            return $ground;
        }

        $decks = $this->deckElevations($elements, $x, $y, $ground);

        return $decks[$surfaceLevel - 1] ?? null;
    }

    /**
     * Отметка пола под точкой.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     *
     * @return int Отметка.
     */
    private function groundElevation(array $elements, int $x, int $y): int
    {
        $ground = null;
        foreach ($elements as $element) {
            if ($element->getKind() !== 'terrain' || !$this->covers($element, $x, $y)) {
                continue;
            }

            $props = $element->getProps();
            if (($props['kind'] ?? '') === 'water') {
                $depth = $props['depth'] ?? 0;
                $elevation = -max(0, is_numeric($depth) ? (int) $depth : 0);
            } else {
                $elevation = $this->intProp($props, 'elevation', 0);
            }
            $ground = $ground === null ? $elevation : max($ground, $elevation);
        }

        return $ground ?? 0;
    }

    /**
     * Отметки настилов и проходимой крыши выше пола.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $ground Отметка пола.
     *
     * @return array<int, int> Отметки по возрастанию.
     */
    private function deckElevations(array $elements, int $x, int $y, int $ground): array
    {
        $elevations = [];
        foreach ($elements as $element) {
            if ($element->getKind() !== 'support' || !$this->covers($element, $x, $y)) {
                continue;
            }

            $props = $element->getProps();
            $kind = $props['kind'] ?? '';
            $isDeck = in_array($kind, self::DECK_KINDS, true) || ($kind === 'roof' && ($props['walkable'] ?? false) === true);
            if (!$isDeck) {
                continue;
            }

            $elevation = $this->intProp($props, 'elevation', 0);
            if ($elevation <= $ground || in_array($elevation, $elevations, true)) {
                continue;
            }

            $elevations[] = $elevation;
        }

        sort($elevations, SORT_NUMERIC);

        return $elevations;
    }

    /**
     * Покрывает ли элемент точку.
     *
     * @param GameSceneElementRecord $element Элемент.
     * @param int $x Координата.
     * @param int $y Координата.
     *
     * @return bool Флаг.
     */
    private function covers(GameSceneElementRecord $element, int $x, int $y): bool
    {
        return $this->geometry->circleTouches($element->getShape(), $x, $y, 1);
    }

    /**
     * Целое число в свойствах элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $name Ключ.
     * @param int $default Значение по умолчанию.
     *
     * @return int Значение.
     */
    private function intProp(array $props, string $name, int $default): int
    {
        $value = $props[$name] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }
}
