<?php

declare(strict_types=1);

namespace Mifrial\Tools\MapRegion;

use Imagick;
use RuntimeException;

/**
 * Обводит однотипные цветовые пятна на растровой карте.
 *
 * Инструмент одноразовый и живёт вне модулей: он читает исходный эскиз,
 * находит компоненты заданного цвета и отдаёт упрощённые замкнутые контуры
 * в координатах картинки. Дальше импорт масштабирует их в мир карты.
 */
final class RegionTracer
{
    private readonly int $width;

    private readonly int $height;

    /** RGB-байты изображения, по три на пиксель. */
    private readonly string $pixels;

    /**
     * Загружает изображение.
     *
     * @param string $path Путь к png/jpeg/webp.
     *
     * @throws RuntimeException Если файл не читается.
     */
    public function __construct(string $path)
    {
        $image = new Imagick($path);
        $image->setImageColorspace(Imagick::COLORSPACE_SRGB);
        $image->setImageDepth(8);
        $this->width = $image->getImageWidth();
        $this->height = $image->getImageHeight();
        $image->setImageFormat('rgb');
        $pixels = $image->getImageBlob();
        if (!is_string($pixels) || strlen($pixels) < $this->width * $this->height * 3) {
            throw new RuntimeException('Не удалось прочитать пиксели изображения');
        }

        $this->pixels = $pixels;
    }

    /**
     * Ширина исходника.
     *
     * @return int Пиксели.
     */
    public function getWidth(): int
    {
        return $this->width;
    }

    /**
     * Высота исходника.
     *
     * @return int Пиксели.
     */
    public function getHeight(): int
    {
        return $this->height;
    }

    /**
     * Контуры пятен цвета.
     *
     * @param string $hex Цвет `#rrggbb`.
     * @param int $tolerance Допуск на канал.
     * @param int $minArea Минимальная площадь компонента, исходные пиксели.
     * @param int $epsilon Упрощение контура, исходные пиксели.
     *
     * @return array<int, array{points: array<int, array{0: int, 1: int}>, area: int}> Контуры.
     *
     * @throws RuntimeException Если цвет или изображение неверны.
     */
    public function trace(string $hex, int $tolerance, int $minArea, int $epsilon = 2): array
    {
        $rgb = $this->parseHex($hex);
        $mask = $this->mask($rgb, $tolerance);
        $labels = new \SplFixedArray($this->width * $this->height);
        $components = $this->components($mask, $labels);
        $contours = [];
        foreach ($components as $component) {
            if ($component['area'] < $minArea) {
                continue;
            }
            $points = $this->componentContour($labels, $component);
            if (count($points) < 3) {
                continue;
            }
            $contours[] = [
                'points' => $this->simplify($points, $epsilon),
                'area' => $component['area'],
            ];
        }

        return $contours;
    }

    /**
     * Маска пикселей заданного цвета.
     *
     * @param array{0: int, 1: int, 2: int} $rgb Цвет.
     * @param int $tolerance Допуск.
     *
     * @return string Байт на пиксель: 1 — внутри.
     */
    private function mask(array $rgb, int $tolerance): string
    {
        $mask = str_repeat("\0", $this->width * $this->height);
        $offset = 0;
        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                if (
                    abs(ord($this->pixels[$offset]) - $rgb[0]) <= $tolerance
                    && abs(ord($this->pixels[$offset + 1]) - $rgb[1]) <= $tolerance
                    && abs(ord($this->pixels[$offset + 2]) - $rgb[2]) <= $tolerance
                ) {
                    $mask[$y * $this->width + $x] = "\1";
                }
                $offset += 3;
            }
        }

        return $mask;
    }

    /**
     * Компоненты связности маски.
     *
     * @param string $mask Маска.
     * @param \SplFixedArray<int> $labels Метки компонентов; заполняется.
     *
     * @return array<int, array{label: int, area: int, minX: int, minY: int, maxX: int, maxY: int}> Компоненты.
     */
    private function components(string $mask, \SplFixedArray $labels): array
    {
        $components = [];
        $label = 0;
        for ($start = 0; $start < $this->width * $this->height; $start++) {
            if ($mask[$start] === "\0" || (int) ($labels[$start] ?? 0) !== 0) {
                continue;
            }
            $label++;
            $queue = [$start];
            $head = 0;
            $labels[$start] = $label;
            $area = 0;
            $minX = $this->width;
            $minY = $this->height;
            $maxX = 0;
            $maxY = 0;
            while ($head < count($queue)) {
                $index = $queue[$head++];
                $area++;
                $x = $index % $this->width;
                $y = intdiv($index, $this->width);
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
                foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as $delta) {
                    $nextX = $x + $delta[0];
                    $nextY = $y + $delta[1];
                    if ($nextX < 0 || $nextY < 0 || $nextX >= $this->width || $nextY >= $this->height) {
                        continue;
                    }
                    $next = $nextY * $this->width + $nextX;
                    if ($mask[$next] === "\0" || (int) ($labels[$next] ?? 0) !== 0) {
                        continue;
                    }
                    $labels[$next] = $label;
                    $queue[] = $next;
                }
            }
            $components[] = [
                'label' => $label,
                'area' => $area,
                'minX' => $minX,
                'minY' => $minY,
                'maxX' => $maxX,
                'maxY' => $maxY,
            ];
        }

        return $components;
    }

    /**
     * Внешний контур компонента по границам пикселей.
     *
     * @param \SplFixedArray<int> $labels Метки.
     * @param array{label: int, area: int, minX: int, minY: int, maxX: int, maxY: int} $component Компонент.
     *
     * @return array<int, array{0: int, 1: int}> Углы контура.
     */
    private function componentContour(\SplFixedArray $labels, array $component): array
    {
        $label = $component['label'];
        $edges = [];
        for ($y = $component['minY']; $y <= $component['maxY']; $y++) {
            for ($x = $component['minX']; $x <= $component['maxX']; $x++) {
                $index = $y * $this->width + $x;
                if ((int) ($labels[$index] ?? 0) !== $label) {
                    continue;
                }
                $top = $y === 0 ? 0 : (int) ($labels[$index - $this->width] ?? 0);
                if ($top !== $label) {
                    $this->addEdge($edges, $x, $y, $x + 1, $y);
                }
                $right = $x === $this->width - 1 ? 0 : (int) ($labels[$index + 1] ?? 0);
                if ($right !== $label) {
                    $this->addEdge($edges, $x + 1, $y, $x + 1, $y + 1);
                }
                $bottom = $y === $this->height - 1 ? 0 : (int) ($labels[$index + $this->width] ?? 0);
                if ($bottom !== $label) {
                    $this->addEdge($edges, $x + 1, $y + 1, $x, $y + 1);
                }
                $left = $x === 0 ? 0 : (int) ($labels[$index - 1] ?? 0);
                if ($left !== $label) {
                    $this->addEdge($edges, $x, $y + 1, $x, $y);
                }
            }
        }

        $points = $this->longestLoop($edges);

        return $this->removeCollinear($points);
    }

    /**
     * Добавляет направленное ребро решётки.
     *
     * @param array<int, array<int, int>> $edges Рёбра.
     * @param int $x1 Начало X.
     * @param int $y1 Начало Y.
     * @param int $x2 Конец X.
     * @param int $y2 Конец Y.
     *
     * @return void
     */
    private function addEdge(array &$edges, int $x1, int $y1, int $x2, int $y2): void
    {
        $start = $y1 * ($this->width + 1) + $x1;
        $end = $y2 * ($this->width + 1) + $x2;
        $edges[$start][] = $end;
    }

    /**
     * Самый длинный замкнутый цикл из рёбер.
     *
     * @param array<int, array<int, int>> $edges Рёбра.
     *
     * @return array<int, array{0: int, 1: int}> Углы.
     */
    private function longestLoop(array $edges): array
    {
        $best = [];
        while ($edges !== []) {
            $start = array_key_first($edges);
            $loop = [];
            $current = $start;
            $guard = 0;
            while (isset($edges[$current]) && $edges[$current] !== []) {
                $next = array_pop($edges[$current]);
                if ($edges[$current] === []) {
                    unset($edges[$current]);
                }
                $loop[] = [$current % ($this->width + 1), intdiv($current, $this->width + 1)];
                $current = $next;
                if ($current === $start || ++$guard > 200000) {
                    break;
                }
            }
            if (count($loop) > count($best)) {
                $best = $loop;
            }
        }

        return $best;
    }

    /**
     * Убирает вершины на прямых участках.
     *
     * @param array<int, array{0: int, 1: int}> $points Точки.
     *
     * @return array<int, array{0: int, 1: int}> Точки без лишних.
     */
    private function removeCollinear(array $points): array
    {
        $count = count($points);
        if ($count < 3) {
            return $points;
        }
        $result = [];
        for ($index = 0; $index < $count; $index++) {
            $previous = $points[($index - 1 + $count) % $count];
            $point = $points[$index];
            $next = $points[($index + 1) % $count];
            $first = [$point[0] - $previous[0], $point[1] - $previous[1]];
            $second = [$next[0] - $point[0], $next[1] - $point[1]];
            if ($first[0] * $second[1] - $first[1] * $second[0] === 0) {
                continue;
            }
            $result[] = $point;
        }

        return $result;
    }

    /**
     * Упрощение Дугласа — Пекера.
     *
     * @param array<int, array{0: int, 1: int}> $points Точки.
     * @param float $epsilon Допуск.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     */
    private function simplify(array $points, float $epsilon): array
    {
        if (count($points) < 3) {
            return $points;
        }
        $first = 0;
        $last = count($points) - 1;
        $maxDistance = 0.0;
        $index = 0;
        for ($position = 1; $position < $last; $position++) {
            $distance = $this->segmentDistance($points[$position], $points[$first], $points[$last]);
            if ($distance <= $maxDistance) {
                continue;
            }
            $maxDistance = $distance;
            $index = $position;
        }
        if ($maxDistance <= $epsilon) {
            return [$points[$first], $points[$last]];
        }
        $left = $this->simplify(array_slice($points, 0, $index + 1), $epsilon);
        $right = $this->simplify(array_slice($points, $index), $epsilon);

        return array_merge(array_slice($left, 0, -1), $right);
    }

    /**
     * Расстояние точки до отрезка.
     *
     * @param array{0: int, 1: int} $point Точка.
     * @param array{0: int, 1: int} $start Начало.
     * @param array{0: int, 1: int} $end Конец.
     *
     * @return float Расстояние.
     */
    private function segmentDistance(array $point, array $start, array $end): float
    {
        $dx = $end[0] - $start[0];
        $dy = $end[1] - $start[1];
        $length = $dx * $dx + $dy * $dy;
        if ($length === 0) {
            return hypot($point[0] - $start[0], $point[1] - $start[1]);
        }
        $projection = (($point[0] - $start[0]) * $dx + ($point[1] - $start[1]) * $dy) / $length;
        $projection = max(0.0, min(1.0, $projection));
        $x = $start[0] + $projection * $dx;
        $y = $start[1] + $projection * $dy;

        return hypot($point[0] - $x, $point[1] - $y);
    }

    /**
     * Разбирает `#rrggbb`.
     *
     * @param string $hex Цвет.
     *
     * @return array{0: int, 1: int, 2: int} RGB.
     *
     * @throws RuntimeException Если цвет неверный.
     */
    private function parseHex(string $hex): array
    {
        if (preg_match('/^#?([0-9a-f]{6})$/i', $hex, $matches) !== 1) {
            throw new RuntimeException('Цвет должен быть в формате #rrggbb');
        }

        return [
            (int) hexdec(substr($matches[1], 0, 2)),
            (int) hexdec(substr($matches[1], 2, 2)),
            (int) hexdec(substr($matches[1], 4, 2)),
        ];
    }
}
