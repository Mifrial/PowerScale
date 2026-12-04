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
    // Опоры, которые являются поверхностью для фигуры.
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

        if ($surfaceLevel < 0) {
            return null;
        }

        $deck = $this->deckSurfaces($elements, $x, $y, $ground, $resolution)[$surfaceLevel - 1] ?? null;
        if ($deck === null) {
            return null;
        }

        // Уровень — это слой, а его отметка у марша меняется вдоль наклона:
        // фигура на нижней ступени стоит на уровне лестницы, но не на её
        // верхнем торце. Шаг с пола и спуск на пол считаются от точки.
        return (int) round($this->pointElevation($deck['element'], $deck['top'], $x, $y, $elements));
    }

    /**
     * Элемент, дающий поверхность указанного уровня в точке.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень поверхности.
     * @param int $resolution Разрешение сцены.
     *
     * @return GameSceneElementRecord|null Элемент или null.
     */
    public function surfaceElementAt(
        array $elements,
        int $x,
        int $y,
        int $surfaceLevel,
        int $resolution = 64,
    ): ?GameSceneElementRecord {
        if ($surfaceLevel <= 0) {
            return null;
        }

        $ground = $this->groundElevation($elements, $x, $y);

        return $this->deckSurfaces($elements, $x, $y, $ground, $resolution)[$surfaceLevel - 1]['element'] ?? null;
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
     * Настилы и проходимая крыша выше пола по возрастанию верхней отметки.
     *
     * Порядок уровней задаёт верхняя отметка, а не высота под ногами: у марша
     * она постоянна и не должна менять номер слоя вдоль ступеней.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $ground Отметка пола.
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return array<int, array{element: GameSceneElementRecord, top: int}> Настилы по возрастанию.
     */
    private function deckSurfaces(array $elements, int $x, int $y, int $ground, int $resolution): array
    {
        $decks = [];
        $tops = [];
        foreach ($elements as $element) {
            if (!$this->covers($element, $x, $y)) {
                continue;
            }

            $top = $this->walkableTop($element, $resolution);
            if ($top === null || $top <= $ground || in_array($top, $tops, true)) {
                continue;
            }

            $tops[] = $top;
            $decks[] = ['element' => $element, 'top' => $top];
        }

        usort($decks, static fn (array $left, array $right): int => $left['top'] <=> $right['top']);

        return $decks;
    }

    /**
     * Отметка поверхности элемента в точке.
     *
     * У моста и крыши она ровная, у марша — линейно меняется от нижнего торца
     * к верхнему. Низ марша лежит на поверхности под ним, верх задаёт
     * `elevation` опоры.
     *
     * @param GameSceneElementRecord $element Элемент.
     * @param int $top Верхняя отметка элемента.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     *
     * @return float Отметка.
     */
    private function pointElevation(
        GameSceneElementRecord $element,
        int $top,
        int $x,
        int $y,
        array $elements,
    ): float {
        $props = $element->getProps();
        $shape = $element->getShape();
        $kind = (string) ($props['kind'] ?? '');
        $isRamp = $element->getKind() === 'support'
            && ($kind === 'ramp' || $kind === 'stairs')
            && ($shape['type'] ?? null) === 'rect';
        if (!$isRamp) {
            return (float) $top;
        }

        $width = $this->intProp($shape, 'w', 0);
        $height = $this->intProp($shape, 'h', 0);
        if ($width <= 0 || $height <= 0) {
            return (float) $top;
        }

        $rotation = is_numeric($props['rotation'] ?? null) ? (float) $props['rotation'] : 0.0;
        $radians = deg2rad(fmod(fmod($rotation, 360.0) + 360.0, 360.0));
        $horizontal = $width >= $height;
        $half = ($horizontal ? $width : $height) / 2;
        $axis = $horizontal
            ? [cos($radians), sin($radians)]
            : [-sin($radians), cos($radians)];
        $center = [
            $this->intProp($shape, 'x', 0) + $width / 2,
            $this->intProp($shape, 'y', 0) + $height / 2,
        ];
        $from = [$center[0] - $axis[0] * $half, $center[1] - $axis[1] * $half];
        $to = [$center[0] + $axis[0] * $half, $center[1] + $axis[1] * $half];

        // Ручная площадка на высоком торце — верхняя ступень: марш доходит до
        // её ближней кромки и дальше идёт ровно. Технические площадки
        // лестницы нарисованы поверх марша и его не обрезают.
        $landing = $this->landingEdge($element, $elements, $from, $to);
        if ($landing !== null) {
            $to = $landing;
        }

        $low = $this->surfaceUnder($elements, $from[0], $from[1], $element->getId(), $top);
        if ($top <= $low) {
            return (float) $top;
        }

        $dx = $to[0] - $from[0];
        $dy = $to[1] - $from[1];
        $length = hypot($dx, $dy);
        if ($length <= 0) {
            return (float) $top;
        }

        $share = (($x - $from[0]) * $dx + ($y - $from[1]) * $dy) / ($length * $length);
        $share = min(1.0, max(0.0, $share));

        return $low + ($top - $low) * $share;
    }

    /**
     * Ближняя к низу кромка ручной площадки на высоком торце марша.
     *
     * @param GameSceneElementRecord $stairs Марш.
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param array{0: float, 1: float} $from Низкий торец.
     * @param array{0: float, 1: float} $to Высокий торец.
     *
     * @return array{0: float, 1: float}|null Кромка или null.
     */
    private function landingEdge(
        GameSceneElementRecord $stairs,
        array $elements,
        array $from,
        array $to,
    ): ?array {
        $dx = $to[0] - $from[0];
        $dy = $to[1] - $from[1];
        $length = hypot($dx, $dy);
        if ($length <= 0) {
            return null;
        }

        $axis = [$dx / $length, $dy / $length];
        $project = static fn (array $point): float => $point[0] * $axis[0] + $point[1] * $axis[1];
        $fromProjection = $project($from);
        $toProjection = $project($to);
        $middle = ($fromProjection + $toProjection) / 2;
        $stairShape = $stairs->getShape();
        $stairBounds = $this->boundsOf($stairShape);
        $edge = null;

        foreach ($elements as $element) {
            $props = $element->getProps();
            $shape = $element->getShape();
            if (
                $element->getId() === $stairs->getId()
                || $element->getKind() !== 'opening'
                || ($props['kind'] ?? '') !== 'stairs'
                || $element->getTargetBoardId() === null
                || ($shape['type'] ?? null) !== 'rect'
                || array_key_exists('generatedByStairs', $props)
            ) {
                continue;
            }

            $bounds = $this->boundsOf($shape);
            if (
                $bounds['x'] >= $stairBounds['x'] + $stairBounds['w']
                || $bounds['x'] + $bounds['w'] <= $stairBounds['x']
                || $bounds['y'] >= $stairBounds['y'] + $stairBounds['h']
                || $bounds['y'] + $bounds['h'] <= $stairBounds['y']
            ) {
                continue;
            }

            $center = [$bounds['x'] + $bounds['w'] / 2, $bounds['y'] + $bounds['h'] / 2];
            if ($project($center) <= $middle) {
                continue;
            }

            $near = min(
                $project([$bounds['x'], $bounds['y']]),
                $project([$bounds['x'] + $bounds['w'], $bounds['y']]),
                $project([$bounds['x'], $bounds['y'] + $bounds['h']]),
                $project([$bounds['x'] + $bounds['w'], $bounds['y'] + $bounds['h']]),
            );
            if ($near <= $fromProjection + 0.01 || $near >= $toProjection - 0.01) {
                continue;
            }

            $edge = $edge === null ? $near : max($edge, $near);
        }

        if ($edge === null) {
            return null;
        }

        $share = ($edge - $fromProjection) / $length;

        return [$from[0] + $dx * $share, $from[1] + $dy * $share];
    }

    /**
     * Поверхность под точкой: низ марша опирается на неё, а не на ноль поля.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param float $x Координата.
     * @param float $y Координата.
     * @param int $excludeId Элемент, который не считается опорой под собой.
     * @param int $below Верхняя граница: поверхность не выше самого марша.
     *
     * @return int Отметка поверхности.
     */
    private function surfaceUnder(
        array $elements,
        float $x,
        float $y,
        int $excludeId,
        int $below,
    ): int {
        $support = null;
        $deck = null;
        $water = null;
        $terrain = null;
        foreach ($elements as $element) {
            if ($element->getId() === $excludeId) {
                continue;
            }

            if (!in_array($element->getKind(), ['terrain', 'support'], true)) {
                continue;
            }

            $props = $element->getProps();
            if (
                $element->getKind() === 'support'
                && ($props['kind'] ?? '') === 'roof'
                && ($props['walkable'] ?? false) !== true
            ) {
                continue;
            }

            if (!$this->covers($element, (int) round($x), (int) round($y))) {
                continue;
            }

            $elevation = ($props['kind'] ?? '') === 'water'
                ? -max(0, $this->intProp($props, 'depth', 0))
                : $this->intProp($props, 'elevation', 0);
            if ($elevation >= $below) {
                continue;
            }

            if ($element->getKind() === 'support') {
                $support = $support === null ? $elevation : max($support, $elevation);
            } elseif (($props['kind'] ?? '') === 'water') {
                $water = $water === null ? $elevation : max($water, $elevation);
            } elseif (($props['overWater'] ?? false) === true) {
                $deck = $deck === null ? $elevation : max($deck, $elevation);
            } else {
                $terrain = $terrain === null ? $elevation : max($terrain, $elevation);
            }
        }

        foreach ([$support, $deck, $water, $terrain] as $surface) {
            if ($surface !== null) {
                return $surface;
            }
        }

        return 0;
    }

    /**
     * Прямоугольные границы фигуры без поворота.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{x: float, y: float, w: float, h: float} Границы.
     */
    private function boundsOf(array $shape): array
    {
        return [
            'x' => (float) $this->intProp($shape, 'x', 0),
            'y' => (float) $this->intProp($shape, 'y', 0),
            'w' => (float) $this->intProp($shape, 'w', 0),
            'h' => (float) $this->intProp($shape, 'h', 0),
        ];
    }

    /**
     * Спуск с марша ровно у его нижней кромки.
     *
     * Шаг с марша на поверхность под ним у нижней кромки — продолжение
     * ходьбы, а не перепад высоты. Отход в сторону с высокого марша сюда не
     * попадает: проекция цели вдоль марша должна быть у нижнего торца, а
     * отметка цели — совпадать с низом марша.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Начало: точка на марше.
     * @param int $y Начало.
     * @param int $surfaceLevel Уровень марша.
     * @param int $toX Цель.
     * @param int $toY Цель.
     * @param int $toLevel Уровень цели.
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return bool Флаг.
     */
    public function nearRampLow(
        array $elements,
        int $x,
        int $y,
        int $surfaceLevel,
        int $toX,
        int $toY,
        int $toLevel,
        int $resolution = 64,
    ): bool {
        if ($surfaceLevel <= 0) {
            return false;
        }

        $ground = $this->groundElevation($elements, $x, $y);
        $deck = $this->deckSurfaces($elements, $x, $y, $ground, $resolution)[$surfaceLevel - 1] ?? null;
        if ($deck === null) {
            return false;
        }

        $element = $deck['element'];
        $props = $element->getProps();
        $shape = $element->getShape();
        $kind = (string) ($props['kind'] ?? '');
        if (
            $element->getKind() !== 'support'
            || ($kind !== 'ramp' && $kind !== 'stairs')
            || ($shape['type'] ?? null) !== 'rect'
        ) {
            return false;
        }

        $width = $this->intProp($shape, 'w', 0);
        $height = $this->intProp($shape, 'h', 0);
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        $rotation = is_numeric($props['rotation'] ?? null) ? (float) $props['rotation'] : 0.0;
        $radians = deg2rad(fmod(fmod($rotation, 360.0) + 360.0, 360.0));
        $horizontal = $width >= $height;
        $half = ($horizontal ? $width : $height) / 2;
        $axis = $horizontal
            ? [cos($radians), sin($radians)]
            : [-sin($radians), cos($radians)];
        $center = [
            $this->intProp($shape, 'x', 0) + $width / 2,
            $this->intProp($shape, 'y', 0) + $height / 2,
        ];
        $from = [$center[0] - $axis[0] * $half, $center[1] - $axis[1] * $half];
        $to = [$center[0] + $axis[0] * $half, $center[1] + $axis[1] * $half];
        $landing = $this->landingEdge($element, $elements, $from, $to);
        if ($landing !== null) {
            $to = $landing;
        }

        $low = $this->surfaceUnder($elements, $from[0], $from[1], $element->getId(), $deck['top']);
        if ($deck['top'] <= $low) {
            return false;
        }

        $dx = $to[0] - $from[0];
        $dy = $to[1] - $from[1];
        $length = hypot($dx, $dy);
        if ($length <= 0) {
            return false;
        }

        $share = (($toX - $from[0]) * $dx + ($toY - $from[1]) * $dy) / ($length * $length);
        if ($share > 0.05) {
            return false;
        }

        $targetElevation = $this->elevationAt($elements, $toX, $toY, $toLevel, $resolution);

        return $targetElevation !== null && abs($targetElevation - $low) <= max(1, intdiv($resolution, 4));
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
            $isDeck =
                in_array($kind, self::DECK_KINDS, true)
                || ($kind === 'roof' && ($props['walkable'] ?? false) === true);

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
