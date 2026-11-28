<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Разбор геометрических значений сцены: точек, смещений и ручек Безье.
 *
 * Общий для проверки фигур и нормализации свойств декора, чтобы правила
 * координат и ручек не расходились между двумя путями.
 */
final class SceneElementShapeValues
{
    /**
     * Список точек внутри поля.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param string $path Путь.
     * @param int $min Минимум точек.
     * @param array{width: int, height: int} $bounds Границы поля.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если точки недопустимы.
     */
    public function normalizePoints(array $shape, string $path, int $min, array $bounds): array
    {
        $points = $shape['points'] ?? null;
        if (!is_array($points) || !array_is_list($points) || count($points) < $min) {
            throw new SceneInvalidException($path . '.points is invalid');
        }

        $normalized = [];
        foreach ($points as $index => $point) {
            if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is invalid');
            }

            $x = $this->getCoordinate($point[0], $path . '.points[' . $index . '][0]');
            $y = $this->getCoordinate($point[1], $path . '.points[' . $index . '][1]');
            if ($x > $bounds['width'] || $y > $bounds['height']) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is outside the board');
            }

            $normalized[] = [$x, $y];
        }

        return $normalized;
    }

    /**
     * Локальные точки основания: они могут быть отрицательными.
     *
     * @param array<string|int, mixed> $value Основание.
     * @param string $path Путь.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если точки недопустимы.
     */
    public function normalizeLocalPoints(array $value, string $path): array
    {
        $points = $value['points'] ?? null;
        if (!is_array($points) || !array_is_list($points) || count($points) < 3 || count($points) > 64) {
            throw new SceneInvalidException($path . '.points is invalid');
        }

        $normalized = [];
        foreach ($points as $index => $point) {
            if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is invalid');
            }

            $normalized[] = [
                $this->getOffset($point[0], $path . '.points[' . $index . '][0]'),
                $this->getOffset($point[1], $path . '.points[' . $index . '][1]'),
            ];
        }

        return $normalized;
    }

    /**
     * Ручки Безье по вершинам.
     *
     * @param array<string|int, mixed> $value Геометрия.
     * @param string $path Путь.
     * @param int $count Число вершин.
     *
     * @return array<int, array{in: array{0: int, 1: int}, out: array{0: int, 1: int}}>|null Ручки или null.
     *
     * @throws SceneInvalidException Если ручки недопустимы.
     */
    public function normalizeHandles(array $value, string $path, int $count): ?array
    {
        if (!array_key_exists('handles', $value) || $value['handles'] === null) {
            return null;
        }

        $handles = $value['handles'];
        if (!is_array($handles) || !array_is_list($handles) || count($handles) !== $count) {
            throw new SceneInvalidException($path . '.handles is invalid');
        }

        $normalized = [];
        foreach ($handles as $index => $handle) {
            if (!is_array($handle) || !isset($handle['in'], $handle['out'])) {
                throw new SceneInvalidException($path . '.handles[' . $index . '] is invalid');
            }

            $normalized[] = [
                'in' => $this->normalizeOffsetPoint($handle['in'], $path . '.handles[' . $index . '].in'),
                'out' => $this->normalizeOffsetPoint($handle['out'], $path . '.handles[' . $index . '].out'),
            ];
        }

        return $normalized;
    }

    /**
     * Смещение ручки: точка может быть отрицательной.
     *
     * @param mixed $point Точка.
     * @param string $path Путь.
     *
     * @return array{0: int, 1: int} Смещение.
     *
     * @throws SceneInvalidException Если смещение недопустимо.
     */
    public function normalizeOffsetPoint(mixed $point, string $path): array
    {
        if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
            throw new SceneInvalidException($path . ' is invalid');
        }

        return [
            $this->getOffset($point[0], $path . '[0]'),
            $this->getOffset($point[1], $path . '[1]'),
        ];
    }

    /**
     * Целое смещение в пределах ±100000.
     *
     * @param mixed $value Значение.
     * @param string $path Путь.
     *
     * @return int Смещение.
     *
     * @throws SceneInvalidException Если значение неверно.
     */
    public function getOffset(mixed $value, string $path): int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < -100000 || $value > 100000) {
            throw new SceneInvalidException($path . ' is not a valid offset');
        }

        return $value;
    }

    /**
     * Координата точки: неотрицательное целое.
     *
     * @param mixed $value Значение.
     * @param string $path Путь.
     *
     * @return int Координата.
     *
     * @throws SceneInvalidException Если значение неверно.
     */
    public function getCoordinate(mixed $value, string $path): int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < 0) {
            throw new SceneInvalidException($path . ' is not an integer');
        }

        return $value;
    }
}
