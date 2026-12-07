<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

/**
 * Прочитанная строка `map_symbol`: штамп на карте.
 */
final class MapSymbolRecord
{
    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $mapId Карта.
     * @param int $assetId Ассет библиотеки.
     * @param int $x Мировая координата.
     * @param int $y Мировая координата.
     * @param int $scale Масштаб, %.
     * @param int $rotation Поворот, градусы.
     * @param string $mirror Зеркало: none, x, y.
     * @param int $sortOrder Порядок среди штампов.
     * @param array<int, array{0: float, 1: float}>|null $footprint Непроходимый контур.
     * @param array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> $footprintHandles Ручки контура.
     * @param array<int, array{0: float, 1: float}>|null $front Передний план горы.
     * @param array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> $frontHandles Ручки переднего плана.
     * @param array<int, array{0: float, 1: float}>|null $trampledFootprint Контур утоптанной земли.
     * @param array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> $trampledHandles Ручки земли.
     * @param array<int, array{0: float, 1: float}>|null $shadowFootprint Контур тени.
     * @param array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> $shadowHandles Ручки тени.
     * @param bool $trampled Утоптанная земля вокруг штампа.
     * @param int|null $nodeId Узел, который изображает штамп.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $mapId,
        private readonly int $assetId,
        private readonly int $x,
        private readonly int $y,
        private readonly int $scale,
        private readonly int $rotation,
        private readonly string $mirror,
        private readonly int $sortOrder,
        private readonly ?array $footprint,
        private readonly array $footprintHandles,
        private readonly ?array $front,
        private readonly array $frontHandles,
        private readonly ?array $trampledFootprint,
        private readonly array $trampledHandles,
        private readonly ?array $shadowFootprint,
        private readonly array $shadowHandles,
        private readonly bool $trampled,
        private readonly ?int $nodeId,
    ) {
    }

    /**
     * Строка из гидрата SmartTable.
     *
     * @param array<string, mixed> $fields Строка.
     *
     * @return self Запись.
     */
    public static function fromNormalized(array $fields): self
    {
        $footprint = self::polygon($fields['footprint'] ?? null);
        $front = self::polygon($fields['front'] ?? null);
        $trampledFootprint = self::polygon($fields['trampled_footprint'] ?? null);
        $shadowFootprint = self::polygon($fields['shadow_footprint'] ?? null);

        return new self(
            MapValues::requireInt($fields, 'id'),
            MapValues::requireInt($fields, 'map_id'),
            MapValues::requireInt($fields, 'asset_id'),
            MapValues::requireInt($fields, 'x'),
            MapValues::requireInt($fields, 'y'),
            MapValues::requireInt($fields, 'scale'),
            MapValues::requireInt($fields, 'rotation'),
            MapValues::requireString($fields, 'mirror'),
            MapValues::optionalInt($fields, 'sort_order') ?? 0,
            $footprint,
            self::handles($fields['footprint_handles'] ?? null, count($footprint ?? [])),
            $front,
            self::handles($fields['front_handles'] ?? null, count($front ?? [])),
            $trampledFootprint,
            self::handles($fields['trampled_handles'] ?? null, count($trampledFootprint ?? [])),
            $shadowFootprint,
            self::handles($fields['shadow_handles'] ?? null, count($shadowFootprint ?? [])),
            MapValues::optionalBool($fields, 'trampled'),
            MapValues::optionalInt($fields, 'node_id'),
        );
    }

    /**
     * Ручки Безье из JSON-поля: по одной на вершину, недостающие — нулевые.
     *
     * @param mixed $value Значение из строки.
     * @param int $expected Число вершин контура.
     *
     * @return array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> Ручки.
     */
    private static function handles(mixed $value, int $expected): array
    {
        if ($expected <= 0) {
            return [];
        }

        if (!is_array($value) || $value === []) {
            return array_fill(0, $expected, ['in' => [0.0, 0.0], 'out' => [0.0, 0.0]]);
        }

        $handles = [];
        foreach (array_values($value) as $handle) {
            if (!is_array($handle)) {
                return array_fill(0, $expected, ['in' => [0.0, 0.0], 'out' => [0.0, 0.0]]);
            }

            $handles[] = [
                'in' => self::offset($handle['in'] ?? null),
                'out' => self::offset($handle['out'] ?? null),
            ];
        }

        while (count($handles) < $expected) {
            $handles[] = ['in' => [0.0, 0.0], 'out' => [0.0, 0.0]];
        }

        return array_slice($handles, 0, $expected);
    }

    /**
     * Смещение ручки: пара чисел или ноль.
     *
     * @param mixed $value Значение.
     *
     * @return array{0: float, 1: float} Смещение.
     */
    private static function offset(mixed $value): array
    {
        if (!is_array($value) || !isset($value[0], $value[1])) {
            return [0.0, 0.0];
        }

        $x = is_int($value[0]) || is_float($value[0]) ? (float) $value[0] : 0.0;
        $y = is_int($value[1]) || is_float($value[1]) ? (float) $value[1] : 0.0;

        return [$x, $y];
    }

    /**
     * Контур из JSON-поля.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     */
    private static function polygon(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $points = [];
        foreach ($value as $point) {
            if (!is_array($point) || !isset($point[0], $point[1])) {
                return null;
            }

            if (!is_int($point[0]) && !is_float($point[0])) {
                return null;
            }

            if (!is_int($point[1]) && !is_float($point[1])) {
                return null;
            }

            $points[] = [(float) $point[0], (float) $point[1]];
        }

        return $points === [] ? null : $points;
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Карта.
     *
     * @return int Id карты.
     */
    public function getMapId(): int
    {
        return $this->mapId;
    }

    /**
     * Ассет.
     *
     * @return int Id ассета.
     */
    public function getAssetId(): int
    {
        return $this->assetId;
    }

    /**
     * Координата по X.
     *
     * @return int Мировые пиксели.
     */
    public function getX(): int
    {
        return $this->x;
    }

    /**
     * Координата по Y.
     *
     * @return int Мировые пиксели.
     */
    public function getY(): int
    {
        return $this->y;
    }

    /**
     * Масштаб.
     *
     * @return int Проценты.
     */
    public function getScale(): int
    {
        return $this->scale;
    }

    /**
     * Поворот.
     *
     * @return int Градусы.
     */
    public function getRotation(): int
    {
        return $this->rotation;
    }

    /**
     * Зеркало.
     *
     * @return string none|x|y.
     */
    public function getMirror(): string
    {
        return $this->mirror;
    }

    /**
     * Порядок среди штампов.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Непроходимый контур в локальных координатах штампа.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     */
    public function getFootprint(): ?array
    {
        return $this->footprint;
    }

    /**
     * Передний план горы в локальных координатах штампа.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     */
    public function getFront(): ?array
    {
        return $this->front;
    }

    /**
     * Ручки Безье контура основания.
     *
     * @return array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> Ручки.
     */
    public function getFootprintHandles(): array
    {
        return $this->footprintHandles;
    }

    /**
     * Ручки Безье переднего плана.
     *
     * @return array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> Ручки.
     */
    public function getFrontHandles(): array
    {
        return $this->frontHandles;
    }

    /**
     * Контур утоптанной земли в локальных координатах штампа.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     */
    public function getTrampledFootprint(): ?array
    {
        return $this->trampledFootprint;
    }

    /**
     * Ручки Безье контура утоптанной земли.
     *
     * @return array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> Ручки.
     */
    public function getTrampledHandles(): array
    {
        return $this->trampledHandles;
    }

    /**
     * Контур тени в локальных координатах штампа.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     */
    public function getShadowFootprint(): ?array
    {
        return $this->shadowFootprint;
    }

    /**
     * Ручки Безье контура тени.
     *
     * @return array<int, array{in: array{0: float, 1: float}, out: array{0: float, 1: float}}> Ручки.
     */
    public function getShadowHandles(): array
    {
        return $this->shadowHandles;
    }

    /**
     * Рисовать ли утоптанную землю вокруг штампа.
     *
     * @return bool Флаг площадки.
     */
    public function getTrampled(): bool
    {
        return $this->trampled;
    }

    /**
     * Узел, который изображает штамп.
     *
     * @return int|null Id узла или null.
     */
    public function getNodeId(): ?int
    {
        return $this->nodeId;
    }
}
