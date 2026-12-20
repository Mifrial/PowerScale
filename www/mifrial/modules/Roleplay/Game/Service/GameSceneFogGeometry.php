<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use function abs;
use function atan2;
use function base64_decode;
use function base64_encode;
use function ceil;
use function floor;
use function fmod;
use function in_array;
use function max;

use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;

use function rad2deg;
use function str_contains;
use function str_repeat;
use function strlen;

/**
 * Геометрия тумана: круги и сектора чувств на сетке поля.
 *
 * Область задаётся радиусом, формой и высотой глаз источника; стены,
 * мебель и проёмы поля перекрывают луч на высоте глаз.
 */
final class GameSceneFogGeometry
{
    /**
     * Потолок клеток маски поля: огромное поле с мелким сэмплингом
     * автоматически укрупняет клетку, чтобы расчёт и маска оставались
     * в разумных пределах.
     */
    private const MAX_CELLS = 1048576;

    /**
     * Создаёт геометрию.
     *
     * @param GameSceneFogOcclusion $occlusion Перекрытия луча.
     *
     * @return void
     */
    public function __construct(private readonly GameSceneFogOcclusion $occlusion)
    {
    }

    /**
     * Сетка поля по occupancy-клетке.
     *
     * Клетка маски равна `occupancyCell` поля — это та же ручка точности,
     * что и для света/укрытий: по умолчанию ¼ ипари, крупнее — дешевле.
     * Если поле даёт больше `MAX_CELLS` клеток, шаг удваивается.
     *
     * @param GameSceneBoardRecord $board Поле.
     *
     * @return array{width: int, height: int, cell: int} Размеры сетки.
     */
    public function grid(GameSceneBoardRecord $board): array
    {
        $cell = max(1, $board->getOccupancyCell());
        $width = max(1, (int) ceil($board->getBoundWidth() / $cell));
        $height = max(1, (int) ceil($board->getBoundHeight() / $cell));
        while ($width * $height > self::MAX_CELLS) {
            $cell *= 2;
            $width = max(1, (int) ceil($board->getBoundWidth() / $cell));
            $height = max(1, (int) ceil($board->getBoundHeight() / $cell));
        }

        return [
            'width' => $width,
            'height' => $height,
            'cell' => $cell,
        ];
    }

    /**
     * Пустая маска.
     *
     * @param int $width Ширина клеток.
     * @param int $height Высота клеток.
     *
     * @return string Байты маски.
     */
    public function emptyMask(int $width, int $height): string
    {
        return str_repeat("\0", (int) ceil(($width * $height) / 8));
    }

    /**
     * Полная маска поля.
     *
     * @param int $width Ширина клеток.
     * @param int $height Высота клеток.
     *
     * @return string Байты маски.
     */
    public function fullMask(int $width, int $height): string
    {
        $bytes = $this->emptyMask($width, $height);
        $total = $width * $height;
        for ($index = 0; $index < $total; ++$index) {
            $this->setBit($bytes, $index);
        }

        return $bytes;
    }

    /**
     * Маска видимой карты по источникам чувств.
     *
     * @param int $width Ширина клеток.
     * @param int $height Высота клеток.
     * @param int $cell Размер клетки в единицах сцены.
     * @param array<int, array<string, mixed>> $sources Источники чувств.
     * @param array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}> $elements Элементы поля.
     * @param int $resolution Разрешение сцены: единиц сцены в ипари.
     *
     * @return string Байты маски.
     */
    public function terrainMask(
        int $width,
        int $height,
        int $cell,
        array $sources,
        array $elements = [],
        int $resolution = 64,
    ): string {
        $bytes = $this->emptyMask($width, $height);
        foreach ($sources as $source) {
            if (!in_array('terrain', $this->revealsOf($source), true)) {
                continue;
            }

            $this->paintTerrain($bytes, $width, $height, $cell, $source, $elements, $resolution);
        }

        return $bytes;
    }

    /**
     * Видна ли точка категории хотя бы одним источником.
     *
     * @param array<int, array<string, mixed>> $sources Источники чувств.
     * @param string $category Категория: terrain, creatures или objects.
     * @param float $x Координата X.
     * @param float $y Координата Y.
     * @param array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}> $elements Элементы поля.
     * @param int $resolution Разрешение сцены.
     *
     * @return bool Флаг.
     */
    public function isPointVisible(
        array $sources,
        string $category,
        float $x,
        float $y,
        array $elements = [],
        int $resolution = 64,
    ): bool {
        foreach ($sources as $source) {
            if (!in_array($category, $this->revealsOf($source), true)) {
                continue;
            }

            if (!$this->covers($source, $x, $y)) {
                continue;
            }

            if ($elements === []) {
                return true;
            }

            $prepared = $this->occlusion->prepare($elements, $resolution, $this->eyeHeightOf($source));
            $sourceX = (float) ($source['x'] ?? 0);
            $sourceY = (float) ($source['y'] ?? 0);
            if (!$this->occlusion->blocks($prepared, $sourceX, $sourceY, $x, $y, $this->eyeHeightOf($source))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Объединение масок одинаковой длины.
     *
     * @param string $first Маска.
     * @param string $second Маска.
     *
     * @return string Объединение.
     */
    public function mergeMasks(string $first, string $second): string
    {
        $length = max(strlen($first), strlen($second));
        $first = str_pad($first, $length, "\0");
        $second = str_pad($second, $length, "\0");

        return $first | $second;
    }

    /**
     * Кодирует маску в base64.
     *
     * @param string $bytes Байты.
     *
     * @return string Строка.
     */
    public function encodeMask(string $bytes): string
    {
        return base64_encode($bytes);
    }

    /**
     * Декодирует маску из base64.
     *
     * @param mixed $encoded Значение из хранилища.
     * @param int $lengthBytes Ожидаемая длина байт.
     *
     * @return string Байты.
     */
    public function decodeMask(mixed $encoded, int $lengthBytes): string
    {
        $bytes = is_string($encoded) ? base64_decode($encoded, true) : '';
        if (!is_string($bytes) || $bytes === '') {
            return str_repeat("\0", max(0, $lengthBytes));
        }

        return str_pad(substr($bytes, 0, $lengthBytes), $lengthBytes, "\0");
    }

    /**
     * Видна ли клетка точки в маске.
     *
     * @param string $bytes Байты маски.
     * @param int $width Ширина клеток.
     * @param int $height Высота клеток.
     * @param int $cell Размер клетки.
     * @param float $x Координата X.
     * @param float $y Координата Y.
     *
     * @return bool Флаг.
     */
    public function isCellVisible(string $bytes, int $width, int $height, int $cell, float $x, float $y): bool
    {
        $gx = (int) floor($x / $cell);
        $gy = (int) floor($y / $cell);
        if ($gx < 0 || $gy < 0 || $gx >= $width || $gy >= $height) {
            return false;
        }

        return $this->hasBit($bytes, $gy * $width + $gx);
    }

    /**
     * Раскрашивает клетки одного источника.
     *
     * @param string $bytes Маска.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param array<string, mixed> $source Источник.
     * @param array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}> $elements Элементы поля.
     * @param int $resolution Разрешение сцены.
     *
     * @return void
     */
    private function paintTerrain(
        string &$bytes,
        int $width,
        int $height,
        int $cell,
        array $source,
        array $elements,
        int $resolution,
    ): void {
        $radius = (float) ($source['radiusUnits'] ?? 0);
        if ($radius <= 0) {
            return;
        }

        $sx = (float) ($source['x'] ?? 0);
        $sy = (float) ($source['y'] ?? 0);
        $eyeHeight = $this->eyeHeightOf($source);
        $raster = $this->occlusion->raster($elements, $resolution, $cell, $width, $height, $eyeHeight);
        $hasBlocks = str_contains($raster, "\1");
        $minGx = max(0, (int) floor(($sx - $radius) / $cell));
        $maxGx = min($width - 1, (int) floor(($sx + $radius) / $cell));
        $minGy = max(0, (int) floor(($sy - $radius) / $cell));
        $maxGy = min($height - 1, (int) floor(($sy + $radius) / $cell));
        for ($gy = $minGy; $gy <= $maxGy; ++$gy) {
            for ($gx = $minGx; $gx <= $maxGx; ++$gx) {
                $x = ($gx + 0.5) * $cell;
                $y = ($gy + 0.5) * $cell;
                if (!$this->covers($source, $x, $y)) {
                    continue;
                }

                if ($hasBlocks && !$this->rayClear($raster, $width, $height, $cell, $sx, $sy, $x, $y)) {
                    continue;
                }

                $this->setBit($bytes, $gy * $width + $gx);
            }
        }
    }

    /**
     * Проходит ли луч по растру перекрытий до центра клетки.
     *
     * Обход Аманатидеса — Ву: проверяются клетки на пути, кроме целевой —
     * стену видно с её стороны, даже если сама клетка непрозрачна. При
     * попадании луча ровно в угол проверяются обе боковые клетки.
     *
     * @param string $raster Растр перекрытий.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $cell Клетка.
     * @param float $fromX Начало X.
     * @param float $fromY Начало Y.
     * @param float $toX Центр клетки X.
     * @param float $toY Центр клетки Y.
     *
     * @return bool Флаг.
     */
    private function rayClear(
        string $raster,
        int $width,
        int $height,
        int $cell,
        float $fromX,
        float $fromY,
        float $toX,
        float $toY,
    ): bool {
        $column = (int) floor($fromX / $cell);
        $row = (int) floor($fromY / $cell);
        $endColumn = (int) floor($toX / $cell);
        $endRow = (int) floor($toY / $cell);
        if ($column === $endColumn && $row === $endRow) {
            return true;
        }

        $dx = $toX - $fromX;
        $dy = $toY - $fromY;
        $stepX = $dx < 0 ? -1 : 1;
        $stepY = $dy < 0 ? -1 : 1;
        $deltaX = abs($dx) < 0.000001 ? INF : abs($cell / $dx);
        $deltaY = abs($dy) < 0.000001 ? INF : abs($cell / $dy);
        $borderX = ($column + ($stepX > 0 ? 1 : 0)) * $cell;
        $borderY = ($row + ($stepY > 0 ? 1 : 0)) * $cell;
        $nextX = abs($dx) < 0.000001 ? INF : ($borderX - $fromX) / $dx;
        $nextY = abs($dy) < 0.000001 ? INF : ($borderY - $fromY) / $dy;
        $guard = $width + $height;
        while ($guard > 0 && ($column !== $endColumn || $row !== $endRow)) {
            if ($nextX < $nextY) {
                $column += $stepX;
                $nextX += $deltaX;
            } elseif ($nextY < $nextX) {
                $row += $stepY;
                $nextY += $deltaY;
            } else {
                if (
                    $this->blockedCell($raster, $width, $height, $column + $stepX, $row)
                    || $this->blockedCell($raster, $width, $height, $column, $row + $stepY)
                ) {
                    return false;
                }

                $column += $stepX;
                $row += $stepY;
                $nextX += $deltaX;
                $nextY += $deltaY;
            }

            --$guard;
            if ($column < 0 || $row < 0 || $column >= $width || $row >= $height) {
                return true;
            }

            if ($column === $endColumn && $row === $endRow) {
                break;
            }

            if ($raster[$row * $width + $column] !== "\0") {
                return false;
            }
        }

        return true;
    }

    /**
     * Перекрывает ли клетка растра луч; вне поля — нет.
     *
     * @param string $raster Растр.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param int $column Столбец.
     * @param int $row Строка.
     *
     * @return bool Флаг.
     */
    private function blockedCell(string $raster, int $width, int $height, int $column, int $row): bool
    {
        if ($column < 0 || $row < 0 || $column >= $width || $row >= $height) {
            return false;
        }

        return $raster[$row * $width + $column] !== "\0";
    }

    /**
     * Высота глаз источника.
     *
     * @param array<string, mixed> $source Источник.
     *
     * @return float Высота.
     */
    private function eyeHeightOf(array $source): float
    {
        return is_numeric($source['eyeHeight'] ?? null)
            ? max(1.0, (float) $source['eyeHeight'])
            : 1000000.0;
    }

    /**
     * Попадает ли точка в область источника.
     *
     * @param array<string, mixed> $source Источник.
     * @param float $x Точка X.
     * @param float $y Точка Y.
     *
     * @return bool Флаг.
     */
    private function covers(array $source, float $x, float $y): bool
    {
        $radius = (float) ($source['radiusUnits'] ?? 0);
        if ($radius <= 0) {
            return false;
        }

        $dx = $x - (float) ($source['x'] ?? 0);
        $dy = $y - (float) ($source['y'] ?? 0);
        if (($dx * $dx) + ($dy * $dy) > $radius * $radius) {
            return false;
        }

        if (($source['shape'] ?? 'circle') !== 'sector') {
            return true;
        }

        $angle = (int) ($source['angle'] ?? 180);
        if ($angle >= 360) {
            return true;
        }

        $bearing = rad2deg(atan2($dy, $dx));
        $delta = abs(fmod(($bearing - (int) ($source['facing'] ?? 0)) + 540.0, 360.0) - 180.0);

        return $delta <= $angle / 2;
    }

    /**
     * Список того, что раскрывает источник.
     *
     * @param array<string, mixed> $source Источник.
     *
     * @return array<int, string> Токены.
     */
    private function revealsOf(array $source): array
    {
        $reveals = $source['reveals'] ?? [];

        return is_array($reveals) ? array_values(array_filter($reveals, 'is_string')) : [];
    }

    /**
     * Ставит бит маски.
     *
     * @param string $bytes Маска.
     * @param int $index Номер клетки.
     *
     * @return void
     */
    private function setBit(string &$bytes, int $index): void
    {
        $byte = intdiv($index, 8);
        if ($byte >= strlen($bytes)) {
            return;
        }

        $bytes[$byte] = chr(ord($bytes[$byte]) | (1 << ($index % 8)));
    }

    /**
     * Проверяет бит маски.
     *
     * @param string $bytes Маска.
     * @param int $index Номер клетки.
     *
     * @return bool Флаг.
     */
    private function hasBit(string $bytes, int $index): bool
    {
        $byte = intdiv($index, 8);
        if ($byte >= strlen($bytes)) {
            return false;
        }

        return (ord($bytes[$byte]) & (1 << ($index % 8))) !== 0;
    }
}
