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
     * @param array<int, array{0: float, 1: float}>|null $front Передний план горы.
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
        private readonly ?array $front,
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
            self::polygon($fields['footprint'] ?? null),
            self::polygon($fields['front'] ?? null),
            MapValues::optionalInt($fields, 'node_id'),
        );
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
     * Узел, который изображает штамп.
     *
     * @return int|null Id узла или null.
     */
    public function getNodeId(): ?int
    {
        return $this->nodeId;
    }
}
