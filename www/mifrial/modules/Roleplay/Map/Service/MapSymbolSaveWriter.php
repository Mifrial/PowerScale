<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Roleplay\Map\Dto\MapSymbolRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Запись штампов снимка карты.
 */
final class MapSymbolSaveWriter
{
    /**
     * Создаёт писатель.
     *
     * @param MapSymbolStore $symbolStore Штампы.
     *
     * @return void
     */
    public function __construct(
        private readonly MapSymbolStore $symbolStore,
    ) {
    }

    /**
     * Пишет штампы карты.
     *
     * @param int $mapId Карта.
     * @param array<int, array<string, mixed>> $symbols Штампы снимка.
     * @param array<int, int> $nodeMap Id снимка → реальный id узла.
     *
     * @return void
     *
     * @throws MapInvalidException Если штамп неизвестен.
     */
    public function write(int $mapId, array $symbols, array $nodeMap = []): void
    {
        $existing = $this->symbolStore->findSymbols($mapId);
        $existingById = $this->index($existing);
        $kept = [];
        foreach ($symbols as $symbol) {
            $kept[$this->saveSymbol($mapId, $symbol, $nodeMap, $existingById[$symbol['id']] ?? null)] = true;
        }

        foreach ($existing as $symbolRecord) {
            if (!isset($kept[$symbolRecord->getId()])) {
                $this->symbolStore->deleteSymbol($symbolRecord->getId());
            }
        }
    }

    /**
     * Один штамп.
     *
     * @param int $mapId Карта.
     * @param array<string, mixed> $symbol Штамп.
     * @param array<int, int> $nodeMap Id снимка → реальный id узла.
     * @param MapSymbolRecord|null $existing Существующая строка или null.
     *
     * @return int Реальный id.
     *
     * @throws MapInvalidException Если штамп неизвестен.
     */
    private function saveSymbol(int $mapId, array $symbol, array $nodeMap, ?MapSymbolRecord $existing): int
    {
        $fields = $this->fields($mapId, $symbol, $nodeMap, $existing);
        if ($symbol['id'] > 0) {
            if ($existing === null) {
                throw new MapInvalidException('Map symbol is unknown');
            }

            $this->symbolStore->updateSymbol($symbol['id'], $fields);

            return $symbol['id'];
        }

        return $this->symbolStore->addSymbol($fields);
    }

    /**
     * Поля штампа.
     *
     * @param int $mapId Карта.
     * @param array<string, mixed> $symbol Штамп.
     * @param array<int, int> $nodeMap Id снимка → реальный id узла.
     * @param MapSymbolRecord|null $existing Существующая строка или null.
     *
     * @return array<string, mixed> Поля.
     *
     * @throws MapInvalidException Если узел штампа неизвестен.
     */
    private function fields(int $mapId, array $symbol, array $nodeMap, ?MapSymbolRecord $existing): array
    {
        return [
            'map_id' => $mapId,
            'asset_id' => $symbol['assetId'],
            'x' => $symbol['x'],
            'y' => $symbol['y'],
            'scale' => $symbol['scale'],
            'rotation' => $symbol['rotation'],
            'mirror' => $symbol['mirror'],
            'sort_order' => $symbol['sortOrder'],
            'footprint' => $symbol['footprint'] ?? null,
            'footprint_handles' => $symbol['footprintHandles'] ?? [],
            'front' => $symbol['front'] ?? null,
            'front_handles' => $symbol['frontHandles'] ?? [],
            'trampled_footprint' => $symbol['trampledFootprint'] ?? null,
            'trampled_handles' => $symbol['trampledHandles'] ?? [],
            'shadow_footprint' => $symbol['shadowFootprint'] ?? null,
            'shadow_handles' => $symbol['shadowHandles'] ?? [],
            'trampled' => $symbol['trampled'] ?? false,
            'node_id' => $this->nodeId($symbol['nodeId'] ?? null, $nodeMap, $existing),
        ];
    }

    /**
     * Реальный id узла: новый узел маппится, старый остаётся, отсутствие
     * значения сохраняет прежнюю связь.
     *
     * @param int|null $nodeId Id узла из снимка.
     * @param array<int, int> $nodeMap Id снимка → реальный id.
     * @param MapSymbolRecord|null $existing Существующая строка.
     *
     * @return int|null Id узла или null.
     *
     * @throws MapInvalidException Если узел не найден в карте снимка.
     */
    private function nodeId(?int $nodeId, array $nodeMap, ?MapSymbolRecord $existing): ?int
    {
        if ($nodeId === null) {
            return $existing?->getNodeId();
        }

        if ($nodeId < 0) {
            if (!isset($nodeMap[$nodeId])) {
                throw new MapInvalidException('Map symbol node is unknown');
            }

            return $nodeMap[$nodeId];
        }

        return $nodeId;
    }

    /**
     * Существующие строки.
     *
     * @param array<int, MapSymbolRecord> $records Штампы.
     *
     * @return array<int, MapSymbolRecord> Id → запись.
     */
    private function index(array $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            $ids[$record->getId()] = $record;
        }

        return $ids;
    }
}
