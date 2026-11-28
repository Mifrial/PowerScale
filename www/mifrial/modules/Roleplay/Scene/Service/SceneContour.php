<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Контур нормализованного shape: точки полигона с разворотом ручек Безье.
 *
 * Отделяет чтение геометрии от проверок попадания, чтобы `SceneGeometry`
 * оставался про расстояния, а не про разбор shape.
 */
final class SceneContour
{
    private const SAMPLES_PER_SEGMENT = 12;

    /**
     * Замкнутый контур: вершины полигона или развёрнутая кривая.
     *
     * Для `wall` ручек нет, поэтому возвращаются исходные точки.
     *
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    public function of(array $shape): array
    {
        $points = $this->points($shape);
        $handles = $this->handles($shape, count($points));

        return $handles === null ? $points : $this->flatten($points, $handles);
    }

    /**
     * Точки геометрии.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function points(array $shape): array
    {
        $points = $shape['points'] ?? null;
        if (!is_array($points) || !array_is_list($points)) {
            throw new SceneInvalidException('Scene shape points are invalid');
        }

        $normalized = [];
        foreach ($points as $point) {
            $normalized[] = $this->offsetPoint($point);
        }

        return $normalized;
    }

    /**
     * Ручки Безье по вершинам.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param int $count Число вершин.
     *
     * @return array<int, array{in: array{0: int, 1: int}, out: array{0: int, 1: int}}>|null Ручки.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function handles(array $shape, int $count): ?array
    {
        if (!array_key_exists('handles', $shape) || $shape['handles'] === null) {
            return null;
        }

        $handles = $shape['handles'];
        if (!is_array($handles) || !array_is_list($handles) || count($handles) !== $count) {
            throw new SceneInvalidException('Scene shape handles are invalid');
        }

        $normalized = [];
        foreach ($handles as $handle) {
            $normalized[] = $this->handle($handle);
        }

        return $normalized;
    }

    /**
     * Ручки одной вершины.
     *
     * @param mixed $handle Значение.
     *
     * @return array{in: array{0: int, 1: int}, out: array{0: int, 1: int}} Ручка.
     *
     * @throws SceneInvalidException Если геометрия битая.
     */
    private function handle(mixed $handle): array
    {
        if (!is_array($handle) || !array_key_exists('in', $handle) || !array_key_exists('out', $handle)) {
            throw new SceneInvalidException('Scene shape handle is invalid');
        }

        return [
            'in' => $this->offsetPoint($handle['in']),
            'out' => $this->offsetPoint($handle['out']),
        ];
    }

    /**
     * Пара целых координат или смещений.
     *
     * @param mixed $point Значение.
     *
     * @return array{0: int, 1: int} Пара.
     *
     * @throws SceneInvalidException Если значение не пара.
     */
    private function offsetPoint(mixed $point): array
    {
        if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
            throw new SceneInvalidException('Scene shape point is invalid');
        }

        return [$this->intValue($point[0]), $this->intValue($point[1])];
    }

    /**
     * Разворачивает замкнутый контур с ручками в полилинию.
     *
     * @param array<int, array{0: int, 1: int}> $points Вершины.
     * @param array<int, array{in: array{0: int, 1: int}, out: array{0: int, 1: int}}> $handles Ручки.
     *
     * @return array<int, array{0: int, 1: int}> Полилиния.
     */
    private function flatten(array $points, array $handles): array
    {
        $count = count($points);
        if ($count < 3 || !$this->hasCurve($handles)) {
            return $points;
        }

        $flat = [];
        for ($index = 0; $index < $count; $index += 1) {
            $next = ($index + 1) % $count;
            $flat = array_merge(
                $flat,
                $this->segment($points[$index], $points[$next], $handles[$index]['out'], $handles[$next]['in']),
            );
        }

        return $flat;
    }

    /**
     * Точки одного сегмента кривой.
     *
     * @param array{0: int, 1: int} $start Начало.
     * @param array{0: int, 1: int} $end Конец.
     * @param array{0: int, 1: int} $startOut Ручка начала.
     * @param array{0: int, 1: int} $endIn Ручка конца.
     *
     * @return array<int, array{0: int, 1: int}> Сэмплы.
     */
    private function segment(array $start, array $end, array $startOut, array $endIn): array
    {
        $controlOne = [$start[0] + $startOut[0], $start[1] + $startOut[1]];
        $controlTwo = [$end[0] + $endIn[0], $end[1] + $endIn[1]];

        $samples = [];
        for ($step = 0; $step < self::SAMPLES_PER_SEGMENT; $step += 1) {
            $samples[] = $this->cubicPoint(
                $start,
                $controlOne,
                $controlTwo,
                $end,
                $step / self::SAMPLES_PER_SEGMENT,
            );
        }

        return $samples;
    }

    /**
     * Есть ли в контуре хоть одна ненулевая ручка.
     *
     * @param array<int, array{in: array{0: int, 1: int}, out: array{0: int, 1: int}}> $handles Ручки.
     *
     * @return bool Флаг.
     */
    private function hasCurve(array $handles): bool
    {
        foreach ($handles as $handle) {
            if ($handle['in'] !== [0, 0] || $handle['out'] !== [0, 0]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Точка кубической кривой.
     *
     * @param array{0: int, 1: int} $start Начало.
     * @param array{0: int, 1: int} $controlOne Первая ручка.
     * @param array{0: int, 1: int} $controlTwo Вторая ручка.
     * @param array{0: int, 1: int} $end Конец.
     * @param float $t Параметр 0…1.
     *
     * @return array{0: int, 1: int} Точка.
     */
    private function cubicPoint(array $start, array $controlOne, array $controlTwo, array $end, float $t): array
    {
        $inverse = 1 - $t;
        $a = $inverse * $inverse * $inverse;
        $b = 3 * $inverse * $inverse * $t;
        $c = 3 * $inverse * $t * $t;
        $d = $t * $t * $t;

        return [
            (int) round($a * $start[0] + $b * $controlOne[0] + $c * $controlTwo[0] + $d * $end[0]),
            (int) round($a * $start[1] + $b * $controlOne[1] + $c * $controlTwo[1] + $d * $end[1]),
        ];
    }

    /**
     * Целое значение.
     *
     * @param mixed $value Значение.
     *
     * @return int Значение.
     *
     * @throws SceneInvalidException Если значение не целое.
     */
    private function intValue(mixed $value): int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value)) {
            throw new SceneInvalidException('Scene shape value is invalid');
        }

        return $value;
    }
}
