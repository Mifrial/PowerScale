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
     * Мебель, у которой без явного `climbable` верхушка проходима.
     *
     * Набор совпадает с `SCENE_FURNITURE_OPTIONS` на фронте; подъём
     * определяется высотой, а не подтипом.
     */
    private const FURNITURE_KINDS = [
        'bed', 'table', 'desk', 'chair', 'armchair', 'sofa', 'stool', 'bench',
        'chest', 'dresser', 'wardrobe', 'shelf', 'barrel', 'basket', 'rug', 'fireplace',
    ];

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
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return int|null Отметка.
     */
    public function elevationAt(array $elements, int $x, int $y, int $surfaceLevel, int $resolution = 64): ?int
    {
        $ground = $this->groundElevation($elements, $x, $y);
        if ($surfaceLevel === 0) {
            return $ground;
        }

        $decks = $this->deckElevations($elements, $x, $y, $ground, $resolution);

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
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return array<int, int> Отметки по возрастанию.
     */
    private function deckElevations(array $elements, int $x, int $y, int $ground, int $resolution): array
    {
        $elevations = [];
        foreach ($elements as $element) {
            if (!$this->covers($element, $x, $y)) {
                continue;
            }

            $top = $this->walkableTop($element, $resolution);
            if ($top === null) {
                continue;
            }

            if ($top <= $ground || in_array($top, $elevations, true)) {
                continue;
            }

            $elevations[] = $top;
        }

        sort($elevations, SORT_NUMERIC);

        return $elevations;
    }

    /**
     * Отметка ходимой верхушки элемента или null, если поверхности нет.
     *
     * Для опоры это её `elevation`, для предмета — `elevation + height`.
     * Явный `climbable` включает верхушку любого препятствия; без него
     * подъём выводится из высоты известной мебели.
     *
     * @param GameSceneElementRecord $element Элемент.
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return int|null Отметка верхушки.
     */
    public function walkableTop(GameSceneElementRecord $element, int $resolution = 64): ?int
    {
        $props = $element->getProps();
        $kind = (string) ($props['kind'] ?? '');
        $height = $this->intProp($props, 'height', 0);
        $bottom = $this->intProp($props, 'elevation', 0);

        if ($element->getKind() === 'support') {
            $isDeck = in_array($kind, self::DECK_KINDS, true) || ($kind === 'roof' && ($props['walkable'] ?? false) === true);

            return $isDeck ? $bottom : null;
        }

        if (!in_array($element->getKind(), ['obstacle', 'decor'], true) || $height <= 0) {
            return null;
        }

        $explicit = $props['climbable'] ?? null;
        if (is_bool($explicit)) {
            return $explicit ? $bottom + $height : null;
        }

        $byPreset = in_array($kind, self::FURNITURE_KINDS, true) && $height <= max(1, $resolution);

        return $byPreset ? $bottom + $height : null;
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
