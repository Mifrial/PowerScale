<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Плоская геометрия сцены: вписывание круга и пересечение с фигурой.
 *
 * Класс хранит только математику нормализованных shape. Какие элементы
 * блокируют ход, решает вызывающий: `obstacle`, закрытый проём и фигуры игры
 * имеют разную политику и живут в Game.
 */
final class SceneGeometry
{
    /**
     * Создаёт проверки.
     *
     * @param SceneContour $contour Разбор контура.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneContour $contour,
    ) {
    }

    /**
     * Круг целиком внутри `rect` или `polygon`.
     *
     * Для полигона с ручками Безье контур разворачивается в полилинию; центр
     * должен быть внутри, а расстояние до каждой стороны — не меньше радиуса.
     *
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     * @param int $x Центр круга.
     * @param int $y Центр круга.
     * @param int $radius Радиус круга.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    public function containsCircle(array $shape, int $x, int $y, int $radius): bool
    {
        return match ($shape['type'] ?? null) {
            'rect' => $this->rectContains($shape, $x, $y, $radius),
            'polygon' => $this->polygonContains($shape, $x, $y, $radius),
            default => false,
        };
    }

    /**
     * Круг пересекает `rect`, `circle`, `wall` или `polygon`.
     *
     * Касание считается допустимым: проверка строгая, поэтому круг, стоящий
     * вплотную к препятствию, не блокируется.
     *
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     * @param int $x Центр круга.
     * @param int $y Центр круга.
     * @param int $radius Радиус круга.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    public function circleTouches(array $shape, int $x, int $y, int $radius): bool
    {
        return match ($shape['type'] ?? null) {
            'rect' => $this->rectTouches($shape, $x, $y, $radius),
            'circle' => $this->circleTouchesCircle($shape, $x, $y, $radius),
            'wall' => $this->wallTouches($shape, $x, $y, $radius),
            'polygon' => $this->polygonTouches($shape, $x, $y, $radius),
            default => false,
        };
    }

    /**
     * Прямоугольник полностью вмещает круг.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function rectContains(array $shape, int $x, int $y, int $radius): bool
    {
        $left = $this->intField($shape, 'x');
        $top = $this->intField($shape, 'y');

        return $x - $radius >= $left
            && $y - $radius >= $top
            && $x + $radius <= $left + $this->intField($shape, 'w')
            && $y + $radius <= $top + $this->intField($shape, 'h');
    }

    /**
     * Круг пересекает прямоугольник.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function rectTouches(array $shape, int $x, int $y, int $radius): bool
    {
        $left = $this->intField($shape, 'x');
        $top = $this->intField($shape, 'y');
        $closestX = min(max($x, $left), $left + $this->intField($shape, 'w'));
        $closestY = min(max($y, $top), $top + $this->intField($shape, 'h'));

        return hypot($x - $closestX, $y - $closestY) < $radius;
    }

    /**
     * Круг пересекает другой круг.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function circleTouchesCircle(array $shape, int $x, int $y, int $radius): bool
    {
        $distance = hypot($x - $this->intField($shape, 'cx'), $y - $this->intField($shape, 'cy'));

        return $distance < $radius + $this->intField($shape, 'r');
    }

    /**
     * Круг пересекает стену-полосу.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function wallTouches(array $shape, int $x, int $y, int $radius): bool
    {
        $points = $this->contour->of($shape);
        $limit = $radius + $this->intField($shape, 'width') / 2;
        $count = count($points);
        for ($index = 1; $index < $count; $index += 1) {
            $distance = $this->distanceToSegment([$x, $y], $points[$index - 1], $points[$index]);
            if ($distance < $limit) {
                return true;
            }
        }

        return false;
    }

    /**
     * Круг пересекает полигон: центр внутри или сторона ближе радиуса.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function polygonTouches(array $shape, int $x, int $y, int $radius): bool
    {
        $contour = $this->contour->of($shape);
        if (count($contour) < 3) {
            return false;
        }

        $point = [$x, $y];

        return $this->pointInPolygon($point, $contour)
            || $this->distanceToContour($point, $contour) < $radius;
    }

    /**
     * Полигон полностью вмещает круг.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $x Центр.
     * @param int $y Центр.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function polygonContains(array $shape, int $x, int $y, int $radius): bool
    {
        $contour = $this->contour->of($shape);
        if (count($contour) < 3) {
            return false;
        }

        $point = [$x, $y];

        return $this->pointInPolygon($point, $contour)
            && $this->distanceToContour($point, $contour) >= $radius;
    }

    /**
     * Точка внутри замкнутого полигона.
     *
     * @param array{0: int, 1: int} $point Точка.
     * @param array<int, array{0: int, 1: int}> $polygon Полигон.
     *
     * @return bool Флаг.
     */
    private function pointInPolygon(array $point, array $polygon): bool
    {
        $inside = false;
        $count = count($polygon);
        for ($index = 0, $previous = $count - 1; $index < $count; $previous = $index, $index += 1) {
            if ($this->edgeCrossesRay($point, $polygon[$previous], $polygon[$index])) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * Минимальное расстояние от точки до замкнутого контура.
     *
     * @param array{0: int, 1: int} $point Точка.
     * @param array<int, array{0: int, 1: int}> $contour Контур.
     *
     * @return float Пиксели.
     */
    private function distanceToContour(array $point, array $contour): float
    {
        $count = count($contour);
        $minimum = INF;
        for ($index = 0; $index < $count; $index += 1) {
            $minimum = min(
                $minimum,
                $this->distanceToSegment($point, $contour[$index], $contour[($index + 1) % $count]),
            );
        }

        return $minimum;
    }

    /**
     * Расстояние от точки до отрезка.
     *
     * @param array{0: int, 1: int} $point Точка.
     * @param array{0: int, 1: int} $start Начало.
     * @param array{0: int, 1: int} $end Конец.
     *
     * @return float Пиксели.
     */
    private function distanceToSegment(array $point, array $start, array $end): float
    {
        $segmentX = $end[0] - $start[0];
        $segmentY = $end[1] - $start[1];
        $lengthSquared = $segmentX * $segmentX + $segmentY * $segmentY;
        if ($lengthSquared === 0) {
            return hypot($point[0] - $start[0], $point[1] - $start[1]);
        }

        $projection = (($point[0] - $start[0]) * $segmentX + ($point[1] - $start[1]) * $segmentY)
            / $lengthSquared;
        $clamped = min(1.0, max(0.0, $projection));

        return hypot(
            $point[0] - ($start[0] + $segmentX * $clamped),
            $point[1] - ($start[1] + $segmentY * $clamped),
        );
    }

    /**
     * Пересекает ли ребро луч из точки.
     *
     * @param array{0: int, 1: int} $point Точка.
     * @param array{0: int, 1: int} $previous Начало ребра.
     * @param array{0: int, 1: int} $current Конец ребра.
     *
     * @return bool Флаг.
     */
    private function edgeCrossesRay(array $point, array $previous, array $current): bool
    {
        if (($current[1] > $point[1]) === ($previous[1] > $point[1])) {
            return false;
        }

        $x = ($previous[0] - $current[0]) * ($point[1] - $current[1])
            / ($previous[1] - $current[1])
            + $current[0];

        return $point[0] < $x;
    }

    /**
     * Целое поле геометрии.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param string $key Ключ.
     *
     * @return int Значение.
     *
     * @throws SceneInvalidException Если значения нет.
     */
    private function intField(array $shape, string $key): int
    {
        $value = $shape[$key] ?? null;
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value)) {
            throw new SceneInvalidException('Scene shape value is invalid');
        }

        return $value;
    }
}
