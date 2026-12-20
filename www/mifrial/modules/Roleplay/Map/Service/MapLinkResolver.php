<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Map\Dto\MapNodeRecord;
use Mifrial\Roleplay\Map\Dto\MapRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * Разрешает связанные карты узлов в записи, видимые текущему актору.
 *
 * Имя цели нельзя отдавать всем: посетитель публичной карты не должен узнать
 * название чужой приватной карты по одному только id.
 */
final class MapLinkResolver
{
    /**
     * Создаёт резолвер.
     *
     * @param MapRepository $mapRepository Строки карт.
     * @param MapAccessService $accessService Доступ к картам.
     *
     * @return void
     */
    public function __construct(
        private readonly MapRepository $mapRepository,
        private readonly MapAccessService $accessService,
    ) {
    }

    /**
     * Записи связанных карт, которые актор вправе видеть.
     *
     * @param RequestActor $actor Актор.
     * @param array<int, MapNodeRecord> $nodes Узлы снимка.
     *
     * @return array<int, MapRecord> Id цели → запись.
     */
    public function resolve(RequestActor $actor, array $nodes): array
    {
        $ids = $this->linkedIds($nodes);
        $visible = [];
        foreach ($ids as $id) {
            $mapRecord = $this->findVisible($actor, $id);
            if ($mapRecord !== null) {
                $visible[$id] = $mapRecord;
            }
        }

        return $visible;
    }

    /**
     * Записи связанных карт в пределах разрешённого набора.
     *
     * Ссылка за пределы набора не раскрывается: имя цели остаётся скрытым.
     *
     * @param array<int, MapNodeRecord> $nodes Узлы снимка.
     * @param array<int, int> $allowedMapIds Разрешённые id карт.
     *
     * @return array<int, MapRecord> Id цели → запись.
     */
    public function resolveAllowed(array $nodes, array $allowedMapIds): array
    {
        $allowed = [];
        foreach ($allowedMapIds as $mapId) {
            $allowed[$mapId] = true;
        }

        $visible = [];
        foreach ($this->linkedIds($nodes) as $id) {
            if (!isset($allowed[$id])) {
                continue;
            }

            try {
                $visible[$id] = $this->mapRepository->getById($id);
            } catch (MapNotFoundException | MapInvalidException) {
                continue;
            }
        }

        return $visible;
    }

    /**
     * Уникальные id связанных карт.
     *
     * @param array<int, MapNodeRecord> $nodes Узлы.
     *
     * @return array<int, int> Id.
     */
    private function linkedIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $nodeRecord) {
            $linkedMapId = $nodeRecord->getLinkedMapId();
            if ($linkedMapId !== null) {
                $ids[$linkedMapId] = $linkedMapId;
            }
        }

        return array_values($ids);
    }

    /**
     * Видимая связанная карта или null.
     *
     * @param RequestActor $actor Актор.
     * @param int $mapId Id цели.
     *
     * @return MapRecord|null Запись или null.
     */
    private function findVisible(RequestActor $actor, int $mapId): ?MapRecord
    {
        try {
            $mapRecord = $this->mapRepository->getById($mapId);
        } catch (MapNotFoundException) {
            return null;
        }

        try {
            return $this->accessService->canView($actor, $mapRecord) ? $mapRecord : null;
        } catch (MapInvalidException) {
            // Битая цепочка папок цели делает её невидимой, а не ломает карту.
            return null;
        }
    }
}
