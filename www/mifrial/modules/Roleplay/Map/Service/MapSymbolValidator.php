<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Dto\MapGeometryValues;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Value\MapAssetCollections;
use Mifrial\Roleplay\Map\Value\MapSymbol;

/**
 * Проверка штампов снимка карты: геометрия и ссылка на ассет библиотеки.
 */
final class MapSymbolValidator
{
    /**
     * Создаёт валидатор.
     *
     * @param MapSaveFields $fields Поля снимка.
     * @param MapSaveSets $sets Коллекции снимка.
     * @param IAssetLookup $assetLookup Ассеты библиотеки.
     *
     * @return void
     */
    public function __construct(
        private readonly MapSaveFields $fields,
        private readonly MapSaveSets $sets,
        private readonly IAssetLookup $assetLookup,
    ) {
    }

    /**
     * Штампы снимка.
     *
     * @param array<string|int, mixed> $payload Тело `map`.
     * @param RequestActor $actor Автор публикации.
     * @param array<int, array<string, mixed>> $nodes Узлы снимка.
     *
     * @return array<int, array<string, mixed>> Штампы.
     *
     * @throws MapInvalidException Если штамп недопустим.
     */
    public function symbols(array $payload, RequestActor $actor, array $nodes = []): array
    {
        // Раздел необязателен: старые клиенты и импорты его не присылают.
        if (!array_key_exists('symbols', $payload)) {
            return [];
        }

        $rows = $this->sets->rows($payload, 'symbols', 'map.symbols');
        if (count($rows) > MapSymbol::MAX_COUNT) {
            throw new MapInvalidException('map.symbols has too many items');
        }

        $nodeIds = [];
        foreach ($nodes as $node) {
            $nodeIds[(int) ($node['id'] ?? 0)] = true;
        }

        $symbols = [];
        foreach ($rows as $index => $row) {
            $symbols[] = $this->symbolRow($row, $index, $nodeIds);
        }

        $this->sets->assertUniqueIds($symbols, 'symbols');
        $this->assertAssets($symbols, $actor);

        return $symbols;
    }

    /**
     * Один штамп.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param int $index Индекс.
     * @param array<int, true> $nodeIds Допустимые узлы снимка.
     *
     * @return array<string, mixed> Штамп.
     *
     * @throws MapInvalidException Если штамп недопустим.
     */
    private function symbolRow(array $row, int $index, array $nodeIds): array
    {
        $path = 'symbols[' . $index . ']';
        $footprint = $this->polygon($row, 'footprint', $path);
        $front = $this->polygon($row, 'front', $path);
        $trampledFootprint = $this->polygon($row, 'trampledFootprint', $path);
        $shadowFootprint = $this->polygon($row, 'shadowFootprint', $path);

        return [
            'id' => $this->fields->optionalIdentifier($row, 'id', $path . '.id') ?? 0,
            'assetId' => $this->fields->intValue($row, 'assetId', $path . '.assetId', 1),
            'x' => $this->fields->intValue($row, 'x', $path . '.x', 0, MapSymbol::COORDINATE_MAX),
            'y' => $this->fields->intValue($row, 'y', $path . '.y', 0, MapSymbol::COORDINATE_MAX),
            'scale' => array_key_exists('scale', $row)
                ? $this->fields->intValue($row, 'scale', $path . '.scale', MapSymbol::SCALE_MIN, MapSymbol::SCALE_MAX)
                : 100,
            'rotation' => array_key_exists('rotation', $row)
                ? $this->fields->intValue($row, 'rotation', $path . '.rotation', 0, 359)
                : 0,
            'mirror' => $this->mirror($row, $path),
            'sortOrder' => array_key_exists('sortOrder', $row)
                ? $this->fields->intValue($row, 'sortOrder', $path . '.sortOrder', 0)
                : 0,
            'footprint' => $footprint,
            'footprintHandles' => MapGeometryValues::symbolHandles(
                $row['footprintHandles'] ?? null,
                count($footprint ?? []),
            ),
            'front' => $front,
            'frontHandles' => MapGeometryValues::symbolHandles(
                $row['frontHandles'] ?? null,
                count($front ?? []),
            ),
            'trampledFootprint' => $trampledFootprint,
            'trampledHandles' => MapGeometryValues::symbolHandles(
                $row['trampledHandles'] ?? null,
                count($trampledFootprint ?? []),
            ),
            'shadowFootprint' => $shadowFootprint,
            'shadowHandles' => MapGeometryValues::symbolHandles(
                $row['shadowHandles'] ?? null,
                count($shadowFootprint ?? []),
            ),
            'trampled' => array_key_exists('trampled', $row)
                ? $this->fields->boolValue($row, 'trampled', $path . '.trampled')
                : false,
            'nodeId' => $this->nodeId($row, $path, $nodeIds),
        ];
    }

    /**
     * Узел, который изображает штамп.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $path Путь.
     * @param array<int, true> $nodeIds Допустимые узлы снимка.
     *
     * @return int|null Id узла или null.
     *
     * @throws MapInvalidException Если узел не принадлежит снимку.
     */
    private function nodeId(array $row, string $path, array $nodeIds): ?int
    {
        $nodeId = $this->fields->optionalIdentifier($row, 'nodeId', $path . '.nodeId');
        if ($nodeId === null) {
            return null;
        }

        if (!isset($nodeIds[$nodeId])) {
            throw new MapInvalidException($path . '.nodeId is unknown');
        }

        return $nodeId;
    }

    /**
     * Контур штампа в локальных координатах.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $key Поле контура.
     * @param string $path Путь.
     *
     * @return array<int, array{0: float, 1: float}>|null Контур или null.
     *
     * @throws MapInvalidException Если контур неверен.
     */
    private function polygon(array $row, string $key, string $path): ?array
    {
        if (!array_key_exists($key, $row) || $row[$key] === null) {
            return null;
        }

        $value = $row[$key];
        if (!is_array($value) || !array_is_list($value)) {
            throw new MapInvalidException($path . '.' . $key . ' is not a list');
        }

        $count = count($value);
        if ($count < 3 || $count > MapSymbol::FOOTPRINT_MAX_POINTS) {
            throw new MapInvalidException($path . '.' . $key . ' has invalid point count');
        }

        $points = [];
        foreach ($value as $index => $point) {
            $pointPath = $path . '.' . $key . '[' . $index . ']';
            if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                throw new MapInvalidException($pointPath . ' is not a point');
            }

            $x = $this->coordinate($point[0], $pointPath . '[0]');
            $y = $this->coordinate($point[1], $pointPath . '[1]');
            $points[] = [$x, $y];
        }

        return $points;
    }

    /**
     * Координата точки контура.
     *
     * @param mixed $value Значение.
     * @param string $path Путь.
     *
     * @return float Координата.
     *
     * @throws MapInvalidException Если значение неверно.
     */
    private function coordinate(mixed $value, string $path): float
    {
        if (!is_int($value) && !is_float($value)) {
            throw new MapInvalidException($path . ' is not a number');
        }

        $coordinate = (float) $value;
        if (!is_finite($coordinate) || abs($coordinate) > MapSymbol::FOOTPRINT_COORDINATE_MAX) {
            throw new MapInvalidException($path . ' is out of range');
        }

        return round($coordinate, 2);
    }

    /**
     * Зеркало штампа.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $path Путь.
     *
     * @return string none|x|y.
     *
     * @throws MapInvalidException Если значение неизвестно.
     */
    private function mirror(array $row, string $path): string
    {
        $mirror = (string) $this->fields->optionalStringValue($row, 'mirror', $path . '.mirror');
        if ($mirror === '') {
            return 'none';
        }

        if (!in_array($mirror, MapSymbol::MIRRORS, true)) {
            throw new MapInvalidException($path . '.mirror is invalid');
        }

        return $mirror;
    }

    /**
     * Ассеты обязаны существовать и быть доступны автору.
     *
     * @param array<int, array<string, mixed>> $symbols Штампы.
     * @param RequestActor $actor Автор.
     *
     * @return void
     *
     * @throws MapInvalidException Если ассет неизвестен или чужой.
     */
    private function assertAssets(array $symbols, RequestActor $actor): void
    {
        $assetIds = [];
        foreach ($symbols as $symbol) {
            $assetIds[] = $symbol['assetId'];
        }

        if ($assetIds === []) {
            return;
        }

        $assets = $this->assetLookup->findByIds($assetIds);
        foreach ($assetIds as $assetId) {
            $asset = $assets[$assetId] ?? null;
            if ($asset === null) {
                throw new MapInvalidException('Map symbol asset is unknown');
            }

            if (
                $asset['collectionModule'] !== MapAssetCollections::MODULE
                || $asset['collectionCode'] !== MapAssetCollections::SYMBOLS
            ) {
                throw new MapInvalidException('Map symbol asset is from another collection');
            }

            $isOwn = $asset['ownerId'] === $actor->getUserId();
            if (!$asset['isShared'] && !$isOwn) {
                throw new MapInvalidException('Map symbol asset belongs to another user');
            }
        }
    }
}
