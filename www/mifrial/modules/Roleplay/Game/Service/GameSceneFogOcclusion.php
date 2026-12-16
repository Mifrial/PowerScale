<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;

use function abs;
use function ceil;
use function count;
use function floor;
use function hypot;
use function is_array;
use function is_numeric;
use function max;
use function min;
use function round;
use function sort;
use function sqrt;
use function str_repeat;
use function strlen;

/**
 * Стены, мебель и проёмы на пути луча тумана.
 *
 * Луч идёт на высоте глаз: низкий забор видно поверх, глухая стена выше
 * глаз закрывает, открытая дверь и ворота пропускают, окно — только в полосе
 * между подоконником и перемычкой.
 */
final class GameSceneFogOcclusion
{
    /**
     * Подоконник по умолчанию, ипари.
     */
    private const WINDOW_SILL_IPARI = 0.55;

    /**
     * Перемычка окна по умолчанию, ипари.
     */
    private const WINDOW_LINTEL_IPARI = 1.35;

    /**
     * Допуск пересечения.
     */
    private const EPSILON = 0.000001;

    /**
     * Создаёт проверку.
     *
     * @param SceneGeometry $geometry Плоская геометрия фигур.
     * @param SceneContour $contour Разбор контуров.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneGeometry $geometry,
        private readonly SceneContour $contour,
    ) {
    }

    /**
     * Готовит непрозрачные фигуры и проёмы поля под высоту глаз.
     *
     * @param array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}> $elements Элементы поля.
     * @param int $resolution Разрешение сцены.
     * @param float $eyeHeight Высота глаз над полом.
     *
     * @return array{resolution: int, solids: array<int, array<string, mixed>>, openings: array<int, array{shape: array<string|int, mixed>, props: array<string|int, mixed>}>} Подготовка.
     */
    public function prepare(array $elements, int $resolution, float $eyeHeight): array
    {
        $solids = [];
        $openings = [];
        foreach ($elements as $element) {
            $kind = $element['kind'];
            $props = $element['props'];
            $shape = $element['shape'];
            if ($kind === 'opening') {
                $openings[] = ['shape' => $shape, 'props' => $props];
                continue;
            }

            if ($kind !== 'obstacle' || ($props['blocksVision'] ?? true) === false) {
                continue;
            }

            $height = $props['height'] ?? null;
            if (is_numeric($height) && $eyeHeight >= (float) $height) {
                continue;
            }

            $compiled = $this->compileShape($shape);
            if ($compiled !== null) {
                $solids[] = $compiled;
            }
        }

        return ['resolution' => $resolution, 'solids' => $solids, 'openings' => $openings];
    }

    /**
     * Растр непрозрачных клеток поля на высоте глаз.
     *
     * Клетка маски — occupancy-клетка поля. В растр попадают стены, мебель и
     * другие препятствия выше глаз; открытые двери и ворота вырезают свои
     * клетки, окно — только если глаз между подоконником и перемычкой.
     * Луч по такому растру идёт обходом клеток (DDA), а не перебором всех
     * фигур на каждую клетку маски.
     *
     * @param array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}> $elements Элементы поля.
     * @param int $resolution Разрешение сцены.
     * @param int $cell Размер клетки маски в единицах сцены.
     * @param int $width Ширина сетки.
     * @param int $height Высота сетки.
     * @param float $eyeHeight Высота глаз над полом.
     *
     * @return string Байты растра: "\1" — клетка перекрывает луч.
     */
    public function raster(
        array $elements,
        int $resolution,
        int $cell,
        int $width,
        int $height,
        float $eyeHeight,
    ): string {
        $prepared = $this->prepare($elements, $resolution, $eyeHeight);
        $grid = str_repeat("\0", max(0, $width * $height));
        if ($grid === '') {
            return $grid;
        }

        foreach ($prepared['solids'] as $solid) {
            $circle = $solid['circle'];
            if (is_array($circle) && isset($circle['cx'], $circle['cy'], $circle['r'])) {
                $this->markCircle(
                    $grid,
                    $width,
                    $height,
                    $cell,
                    (float) $circle['cx'],
                    (float) $circle['cy'],
                    (float) $circle['r'],
                );
                continue;
            }

            foreach ($solid['polygons'] as $points) {
                $this->markPolygon($grid, $width, $height, $cell, $points);
            }
        }

        foreach ($prepared['openings'] as $opening) {
            if (!$this->openingPassesHeight($opening['props'], $resolution, $eyeHeight)) {
                continue;
            }

            $compiled = $this->compileShape($opening['shape']);
            if ($compiled !== null) {
                $this->clearCompiled($grid, $width, $height, $cell, $compiled);
            }
        }

        return $grid;
    }

    /**
     * Перекрывает ли что-нибудь луч между точками.
     *
     * @param array{resolution: int, solids: array<int, array<string, mixed>>, openings: array<int, array{shape: array<string|int, mixed>, props: array<string|int, mixed>}>} $prepared Подготовка.
     * @param float $fromX Начало X.
     * @param float $fromY Начало Y.
     * @param float $toX Конец X.
     * @param float $toY Конец Y.
     * @param float $eyeHeight Высота глаз.
     *
     * @return bool Флаг.
     */
    public function blocks(
        array $prepared,
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
        float $eyeHeight,
    ): bool {
        if ($prepared['solids'] === []) {
            return false;
        }

        $dx = $toX - $fromX;
        $dy = $toY - $fromY;
        if (abs($dx) < self::EPSILON && abs($dy) < self::EPSILON) {
            return false;
        }

        $rayMinX = min($fromX, $toX);
        $rayMaxX = max($fromX, $toX);
        $rayMinY = min($fromY, $toY);
        $rayMaxY = max($fromY, $toY);
        foreach ($prepared['solids'] as $solid) {
            $bbox = $solid['bbox'];
            if ($bbox[2] < $rayMinX || $bbox[0] > $rayMaxX || $bbox[3] < $rayMinY || $bbox[1] > $rayMaxY) {
                continue;
            }

            $hit = $this->hitCompiled($solid, $fromX, $fromY, $toX, $toY);
            if ($hit === null) {
                continue;
            }

            $x = $fromX + $dx * $hit;
            $y = $fromY + $dy * $hit;
            if ($this->openingPasses($prepared['openings'], $prepared['resolution'], $eyeHeight, $x, $y)) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Компилирует фигуру в полигоны или круг с габаритом.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array<string, mixed>|null Компиляция или null.
     */
    private function compileShape(array $shape): ?array
    {
        return match ($shape['type'] ?? null) {
            'rect' => $this->compiledPolygons([$this->rectPoints($shape)]),
            'polygon' => $this->compiledPolygons([$this->floatPoints($this->contour->of($shape))]),
            'wall' => $this->compiledPolygons($this->wallQuads($shape)),
            'circle' => $this->compiledCircle($shape),
            default => null,
        };
    }

    /**
     * Углы прямоугольника.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array<int, array{0: float, 1: float}> Углы.
     */
    private function rectPoints(array $shape): array
    {
        $x = (float) ($shape['x'] ?? 0);
        $y = (float) ($shape['y'] ?? 0);
        $w = (float) ($shape['w'] ?? 0);
        $h = (float) ($shape['h'] ?? 0);

        return [
            [$x, $y],
            [$x + $w, $y],
            [$x + $w, $y + $h],
            [$x, $y + $h],
        ];
    }

    /**
     * Квад атаки каждого сегмента стены.
     *
     * @param array<string|int, mixed> $shape Геометрия стены.
     *
     * @return array<int, array<int, array{0: float, 1: float}>> Полигоны.
     */
    private function wallQuads(array $shape): array
    {
        $points = $this->floatPoints($this->contour->of($shape));
        $count = count($points);
        if ($count < 2) {
            return [];
        }

        $halfWidth = max(1.0, (float) ($shape['width'] ?? 0)) / 2;
        $quads = [];
        for ($index = 1; $index < $count; ++$index) {
            $startX = $points[$index - 1][0];
            $startY = $points[$index - 1][1];
            $endX = $points[$index][0];
            $endY = $points[$index][1];
            $dx = $endX - $startX;
            $dy = $endY - $startY;
            $length = hypot($dx, $dy);
            if ($length < self::EPSILON) {
                continue;
            }

            $normalX = -$dy / $length * $halfWidth;
            $normalY = $dx / $length * $halfWidth;
            $quads[] = [
                [$startX + $normalX, $startY + $normalY],
                [$endX + $normalX, $endY + $normalY],
                [$endX - $normalX, $endY - $normalY],
                [$startX - $normalX, $startY - $normalY],
            ];
        }

        return $quads;
    }

    /**
     * Компиляция набора полигонов.
     *
     * @param array<int, array<int, array{0: float, 1: float}>> $polygons Полигоны.
     *
     * @return array<string, mixed>|null Компиляция или null.
     */
    private function compiledPolygons(array $polygons): ?array
    {
        $minX = INF;
        $minY = INF;
        $maxX = -INF;
        $maxY = -INF;
        $usable = [];
        foreach ($polygons as $points) {
            if (count($points) < 3) {
                continue;
            }

            $usable[] = $points;
            foreach ($points as $point) {
                $minX = min($minX, $point[0]);
                $minY = min($minY, $point[1]);
                $maxX = max($maxX, $point[0]);
                $maxY = max($maxY, $point[1]);
            }
        }

        if ($usable === []) {
            return null;
        }

        return [
            'bbox' => [$minX, $minY, $maxX, $maxY],
            'circle' => null,
            'polygons' => $usable,
        ];
    }

    /**
     * Компиляция круга.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array<string, mixed> Компиляция.
     */
    private function compiledCircle(array $shape): array
    {
        $cx = (float) ($shape['cx'] ?? 0);
        $cy = (float) ($shape['cy'] ?? 0);
        $radius = max(0.0, (float) ($shape['r'] ?? 0));

        return [
            'bbox' => [$cx - $radius, $cy - $radius, $cx + $radius, $cy + $radius],
            'circle' => ['cx' => $cx, 'cy' => $cy, 'r' => $radius],
            'polygons' => [],
        ];
    }

    /**
     * Точки контура в дробном виде.
     *
     * @param array<int, array{0: int, 1: int}> $points Точки.
     *
     * @return array<int, array{0: float, 1: float}> Точки.
     */
    private function floatPoints(array $points): array
    {
        $result = [];
        foreach ($points as $point) {
            $result[] = [(float) $point[0], (float) $point[1]];
        }

        return $result;
    }

    /**
     * Попадание луча в скомпилированную фигуру.
     *
     * @param array<string, mixed> $solid Компиляция.
     * @param float $fromX Начало X.
     * @param float $fromY Начало Y.
     * @param float $toX Конец X.
     * @param float $toY Конец Y.
     *
     * @return float|null Параметр или null.
     */
    private function hitCompiled(
        array $solid,
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
    ): ?float {
        $circle = $solid['circle'];
        if (is_array($circle) && isset($circle['cx'], $circle['cy'], $circle['r'])) {
            return $this->hitCircle(
                (float) $circle['cx'],
                (float) $circle['cy'],
                (float) $circle['r'],
                $fromX,
                $fromY,
                $toX,
                $toY,
            );
        }

        $best = null;
        foreach ($solid['polygons'] as $points) {
            $hit = $this->hitPolygon($points, $fromX, $fromY, $toX, $toY);
            if ($hit !== null && ($best === null || $hit < $best)) {
                $best = $hit;
            }
        }

        return $best;
    }

    /**
     * Луч и круг.
     *
     * @param float $cx Центр X.
     * @param float $cy Центр Y.
     * @param float $radius Радиус.
     * @param float $fromX Начало X.
     * @param float $fromY Начало Y.
     * @param float $toX Конец X.
     * @param float $toY Конец Y.
     *
     * @return float|null Параметр или null.
     */
    private function hitCircle(
        float $cx,
        float $cy,
        float $radius,
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
    ): ?float {
        $dx = $toX - $fromX;
        $dy = $toY - $fromY;
        $fx = $fromX - $cx;
        $fy = $fromY - $cy;
        $a = $dx * $dx + $dy * $dy;
        if ($a < self::EPSILON) {
            return null;
        }

        $b = 2 * ($fx * $dx + $fy * $dy);
        $c = $fx * $fx + $fy * $fy - $radius * $radius;
        $discriminant = $b * $b - 4 * $a * $c;
        if ($discriminant < 0) {
            return null;
        }

        $root = sqrt($discriminant);
        $first = (-$b - $root) / (2 * $a);
        $second = (-$b + $root) / (2 * $a);
        if ($first >= 0 && $first <= 1) {
            return $first;
        }

        if ($second >= 0 && $second <= 1) {
            return $second;
        }

        return $first < 0 && $second > 1 ? 0.0 : null;
    }

    /**
     * Луч и простой полигон.
     *
     * @param array<int, array{0: float, 1: float}> $points Вершины.
     * @param float $fromX Начало X.
     * @param float $fromY Начало Y.
     * @param float $toX Конец X.
     * @param float $toY Конец Y.
     *
     * @return float|null Параметр или null.
     */
    private function hitPolygon(
        array $points,
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
    ): ?float {
        $count = count($points);
        $best = null;
        for ($index = 0; $index < $count; ++$index) {
            $next = ($index + 1) % $count;
            $hit = $this->hitSegment(
                $fromX,
                $fromY,
                $toX,
                $toY,
                $points[$index][0],
                $points[$index][1],
                $points[$next][0],
                $points[$next][1],
            );
            if ($hit !== null && ($best === null || $hit < $best)) {
                $best = $hit;
            }
        }

        if ($best === null && $this->pointInPolygon($toX, $toY, $points)) {
            return 1.0;
        }

        return $best;
    }

    /**
     * Пересечение луча и отрезка.
     *
     * @param float $fromX Начало луча X.
     * @param float $fromY Начало луча Y.
     * @param float $toX Конец луча X.
     * @param float $toY Конец луча Y.
     * @param float $startX Начало отрезка X.
     * @param float $startY Начало отрезка Y.
     * @param float $endX Конец отрезка X.
     * @param float $endY Конец отрезка Y.
     *
     * @return float|null Параметр или null.
     */
    private function hitSegment(
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
        float $startX,
        float $startY,
        float $endX,
        float $endY,
    ): ?float {
        $rayX = $toX - $fromX;
        $rayY = $toY - $fromY;
        $edgeX = $endX - $startX;
        $edgeY = $endY - $startY;
        $denominator = $rayX * $edgeY - $rayY * $edgeX;
        if (abs($denominator) < self::EPSILON) {
            return null;
        }

        $offsetX = $startX - $fromX;
        $offsetY = $startY - $fromY;
        $t = ($offsetX * $edgeY - $offsetY * $edgeX) / $denominator;
        $u = ($offsetX * $rayY - $offsetY * $rayX) / $denominator;
        if ($t < 0 || $t > 1 || $u < 0 || $u > 1) {
            return null;
        }

        return $t;
    }

    /**
     * Точка внутри полигона.
     *
     * @param float $x Точка X.
     * @param float $y Точка Y.
     * @param array<int, array{0: float, 1: float}> $points Вершины.
     *
     * @return bool Флаг.
     */
    private function pointInPolygon(float $x, float $y, array $points): bool
    {
        $inside = false;
        $count = count($points);
        for ($index = 0, $previous = $count - 1; $index < $count; $previous = $index, ++$index) {
            $currentX = $points[$index][0];
            $currentY = $points[$index][1];
            $previousX = $points[$previous][0];
            $previousY = $points[$previous][1];
            if (($currentY > $y) === ($previousY > $y)) {
                continue;
            }

            $crossX = ($previousX - $currentX) * ($y - $currentY) / ($previousY - $currentY) + $currentX;
            if ($x < $crossX) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * Отмечает клетки под кругом.
     *
     * @param string $grid Растр.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param float $cx Центр X.
     * @param float $cy Центр Y.
     * @param float $radius Радиус.
     *
     * @return void
     */
    private function markCircle(
        string &$grid,
        int $width,
        int $height,
        int $cell,
        float $cx,
        float $cy,
        float $radius,
    ): void {
        if ($radius <= 0) {
            return;
        }

        $minRow = max(0, (int) floor(($cy - $radius) / $cell));
        $maxRow = min($height - 1, (int) floor(($cy + $radius) / $cell));
        for ($row = $minRow; $row <= $maxRow; ++$row) {
            $dy = (($row + 0.5) * $cell) - $cy;
            if (abs($dy) >= $radius) {
                continue;
            }

            $dx = sqrt(($radius * $radius) - ($dy * $dy));
            $this->fillInterval($grid, $width, $cell, $row, $cx - $dx, $cx + $dx, "\1");
        }
    }

    /**
     * Отмечает клетки под многоугольником построчным заполнением.
     *
     * @param string $grid Растр.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param array<int, array{0: float, 1: float}> $points Вершины.
     *
     * @return void
     */
    private function markPolygon(string &$grid, int $width, int $height, int $cell, array $points): void
    {
        $this->paintPolygon($grid, $width, $height, $cell, $points, "\1");
    }

    /**
     * Перекрашивает клетки под многоугольником построчным заполнением.
     *
     * @param string $grid Растр.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param array<int, array{0: float, 1: float}> $points Вершины.
     * @param string $value Значение клетки.
     *
     * @return void
     */
    private function paintPolygon(
        string &$grid,
        int $width,
        int $height,
        int $cell,
        array $points,
        string $value,
    ): void {
        $count = count($points);
        if ($count < 3) {
            return;
        }

        $minY = INF;
        $maxY = -INF;
        foreach ($points as $point) {
            $minY = min($minY, $point[1]);
            $maxY = max($maxY, $point[1]);
        }

        $minRow = max(0, (int) floor($minY / $cell));
        $maxRow = min($height - 1, (int) floor($maxY / $cell));
        for ($row = $minRow; $row <= $maxRow; ++$row) {
            $y = ($row + 0.5) * $cell;
            $crossings = [];
            for ($index = 0; $index < $count; ++$index) {
                $next = ($index + 1) % $count;
                $x1 = $points[$index][0];
                $y1 = $points[$index][1];
                $x2 = $points[$next][0];
                $y2 = $points[$next][1];
                if (($y1 > $y) === ($y2 > $y)) {
                    continue;
                }

                $crossings[] = $x1 + (($y - $y1) * ($x2 - $x1) / ($y2 - $y1));
            }

            sort($crossings);
            $total = count($crossings);
            for ($index = 0; $index + 1 < $total; $index += 2) {
                $this->fillInterval(
                    $grid,
                    $width,
                    $cell,
                    $row,
                    $crossings[$index],
                    $crossings[$index + 1],
                    $value,
                );
            }
        }
    }

    /**
     * Закрашивает клетки строки, пересекающие интервал X.
     *
     * @param string $grid Растр.
     * @param int $width Ширина.
     * @param int $cell Клетка.
     * @param int $row Строка.
     * @param float $startX Начало.
     * @param float $endX Конец.
     * @param string $value Значение клетки.
     *
     * @return void
     */
    private function fillInterval(
        string &$grid,
        int $width,
        int $cell,
        int $row,
        float $startX,
        float $endX,
        string $value,
    ): void {
        if ($endX < $startX) {
            [$startX, $endX] = [$endX, $startX];
        }

        $minColumn = max(0, (int) floor($startX / $cell));
        $maxColumn = min($width - 1, (int) ceil($endX / $cell) - 1);
        if ($minColumn > $maxColumn) {
            return;
        }

        $offset = $row * $width;
        for ($column = $minColumn; $column <= $maxColumn; ++$column) {
            $grid[$offset + $column] = $value;
        }
    }

    /**
     * Вырезает из растра клетки под проёмом той же геометрией, что и стены.
     *
     * @param string $grid Растр.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param array<string, mixed> $compiled Скомпилированный проём.
     *
     * @return void
     */
    private function clearCompiled(string &$grid, int $width, int $height, int $cell, array $compiled): void
    {
        $circle = $compiled['circle'];
        if (is_array($circle) && isset($circle['cx'], $circle['cy'], $circle['r'])) {
            $cx = (float) $circle['cx'];
            $cy = (float) $circle['cy'];
            $radius = (float) $circle['r'];
            if ($radius <= 0) {
                return;
            }

            $minRow = max(0, (int) floor(($cy - $radius) / $cell));
            $maxRow = min($height - 1, (int) floor(($cy + $radius) / $cell));
            for ($row = $minRow; $row <= $maxRow; ++$row) {
                $dy = (($row + 0.5) * $cell) - $cy;
                if (abs($dy) >= $radius) {
                    continue;
                }

                $dx = sqrt(($radius * $radius) - ($dy * $dy));
                $this->fillInterval($grid, $width, $cell, $row, $cx - $dx, $cx + $dx, "\0");
            }

            return;
        }

        foreach ($compiled['polygons'] as $points) {
            $this->paintPolygon($grid, $width, $height, $cell, $points, "\0");
        }
    }

    /**
     * Пропускает ли проём луч на данной высоте глаз.
     *
     * @param array<string|int, mixed> $props Свойства проёма.
     * @param int $resolution Разрешение.
     * @param float $eyeHeight Высота глаз.
     *
     * @return bool Флаг.
     */
    private function openingPassesHeight(array $props, int $resolution, float $eyeHeight): bool
    {
        if (($props['kind'] ?? '') === 'window') {
            $sill = max(0.0, (float) ($props['sill'] ?? self::WINDOW_SILL_IPARI * $resolution));
            $lintel = max(0.0, (float) ($props['lintel'] ?? self::WINDOW_LINTEL_IPARI * $resolution));
            $top = $lintel > 0 ? $lintel : INF;

            return $eyeHeight >= $sill && $eyeHeight < $top;
        }

        return ($props['state'] ?? 'open') === 'open' || ($props['blocksVision'] ?? true) === false;
    }

    /**
     * Пропускает ли проём точку попадания в стену.
     *
     * @param array<int, array{shape: array<string|int, mixed>, props: array<string|int, mixed>}> $openings Проёмы.
     * @param int $resolution Разрешение.
     * @param float $eyeHeight Высота глаз.
     * @param float $x Точка X.
     * @param float $y Точка Y.
     *
     * @return bool Флаг.
     */
    private function openingPasses(
        array $openings,
        int $resolution,
        float $eyeHeight,
        float $x,
        float $y,
    ): bool {
        foreach ($openings as $opening) {
            if (!$this->pointTouchesShape($opening['shape'], $x, $y)) {
                continue;
            }

            if ($this->openingPassesHeight($opening['props'], $resolution, $eyeHeight)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Попадает ли точка в фигуру проёма.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param float $x Точка X.
     * @param float $y Точка Y.
     *
     * @return bool Флаг.
     */
    private function pointTouchesShape(array $shape, float $x, float $y): bool
    {
        return $this->geometry->circleTouches($shape, (int) round($x), (int) round($y), 1);
    }
}
