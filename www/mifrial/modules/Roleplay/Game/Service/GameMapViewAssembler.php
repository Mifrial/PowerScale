<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameMapRecord;
use Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews;

/**
 * JSON строк набора карт игры.
 */
final class GameMapViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param IMapSharedViews $mapViews Чтение карт.
     *
     * @return void
     */
    public function __construct(
        private readonly IMapSharedViews $mapViews,
    ) {
    }

    /**
     * Строки набора в JSON.
     *
     * @param array<int, GameMapRecord> $rows Строки.
     * @param bool $canManage Видит ли актор скрытые строки.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    public function assembleRows(array $rows, bool $canManage): array
    {
        $mapIds = [];
        foreach ($rows as $record) {
            $mapIds[] = $record->getMapId();
        }

        $summaries = $mapIds === [] ? [] : $this->mapViews->summaries($mapIds);

        $views = [];
        foreach ($rows as $record) {
            $summary = $summaries[$record->getMapId()] ?? null;
            // Игрок не видит битую строку: ему нечего с ней делать.
            if ($summary === null && !$canManage) {
                continue;
            }

            $views[] = $this->assembleRow($record, $summary);
        }

        return $views;
    }

    /**
     * Одна строка в JSON.
     *
     * @param GameMapRecord $record Строка.
     * @param array<string, mixed>|null $summary Краткая карта или null.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleRow(GameMapRecord $record, ?array $summary): array
    {
        return [
            'id' => $record->getId(),
            'mapId' => $record->getMapId(),
            'visibility' => $record->getVisibility(),
            'isCurrent' => $record->isCurrent(),
            'sortOrder' => $record->getSortOrder(),
            'folderCode' => $record->getFolderCode(),
            'map' => $summary,
            'isBroken' => $summary === null,
        ];
    }
}
