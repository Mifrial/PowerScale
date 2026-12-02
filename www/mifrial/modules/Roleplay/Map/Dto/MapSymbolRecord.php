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
        );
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
}
