<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Приводит состав сцены к составу боя.
 *
 * Вызывается внутри транзакции боевой команды: права уже проверены боевым
 * сценарием. Новые участники получают неразмещённую фигуру, ушедшие
 * снимаются; позиции оставшихся фигур не меняются.
 */
final class GameSceneParticipantSync
{
    /**
     * Создаёт синхронизацию.
     *
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneRosterEntry $entries Разбор пары состава.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameScenePieceOwners $owners Владельцы строк персонажей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneRosterEntry $entries,
        private readonly GameSceneMutator $mutator,
        private readonly GameScenePieceOwners $owners,
    ) {
    }

    /**
     * Добавляет новых участников боя и снимает ушедших.
     *
     * @param GameSceneRecord $scene Сцена в `preparing`/`active`.
     * @param list<array{type: string, id: int}> $before Прежний состав боя.
     * @param list<array{type: string, id: int}> $after Новый состав боя.
     *
     * @return void
     *
     * @throws GameInvalidException Если участник недопустим.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function sync(GameSceneRecord $scene, array $before, array $after): void
    {
        $beforeKeys = $this->keys($before);
        $afterKeys = $this->keys($after);
        $added = array_diff_key($afterKeys, $beforeKeys);
        $removed = array_diff_key($beforeKeys, $afterKeys);
        if ($added === [] && $removed === []) {
            return;
        }

        $pieces = $this->pieceRecords($scene->getId());
        $beforePieces = $pieces;
        $changed = $this->remove($scene, $removed, $pieces);
        $changed = $this->add($scene, $added, $pieces) || $changed;
        if (!$changed) {
            return;
        }

        $sceneAfter = $this->scenes->advanceState($scene->getId(), $scene->getStateVersion(), []);
        $this->announce($sceneAfter, $beforePieces);
    }

    /**
     * Пишет изменение состава фигур в журнал сцены.
     *
     * @param GameSceneRecord $sceneAfter Сцена после записи.
     * @param array<string, GamePieceRecord> $beforePieces Фигуры до записи.
     *
     * @return void
     */
    private function announce(GameSceneRecord $sceneAfter, array $beforePieces): void
    {
        $afterPieces = $this->pieceRecords($sceneAfter->getId());
        $added = array_values(array_diff_key($afterPieces, $beforePieces));
        $removed = array_values(array_diff_key($beforePieces, $afterPieces));
        $this->mutator->announce(
            $sceneAfter->getGameId(),
            null,
            null,
            ['sceneId' => $sceneAfter->getId(), 'participants' => count($afterPieces)],
            GameSceneChange::create(
                $sceneAfter,
                $added,
                $removed,
                $this->owners->map($sceneAfter->getGameId(), [...$added, ...$removed]),
            ),
        );
    }

    /**
     * Пары состава по ключу `type:id`.
     *
     * @param list<array{type: string, id: int}> $participants Пары.
     *
     * @return array<string, array{type: string, id: int}> Пары.
     */
    private function keys(array $participants): array
    {
        $keys = [];
        foreach ($participants as $participant) {
            $keys[$participant['type'] . ':' . $participant['id']] = $participant;
        }

        return $keys;
    }

    /**
     * Фигуры состава по ключу `actorKind:actorId`.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<string, GamePieceRecord> Ключ → фигура.
     */
    private function pieceRecords(int $sceneId): array
    {
        $pieces = [];
        foreach ($this->pieces->findByScene($sceneId) as $piece) {
            $actorKind = $piece->getActorKind();
            $actorId = $piece->getActorId();
            if ($actorKind === null || $actorId === null) {
                continue;
            }

            $pieces[$actorKind . ':' . $actorId] = $piece;
        }

        return $pieces;
    }

    /**
     * Снимает фигуры ушедших участников.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<string, array{type: string, id: int}> $removed Ушедшие.
     * @param array<string, GamePieceRecord> $pieces Фигуры по ключу.
     *
     * @return bool Были ли изменения.
     */
    private function remove(GameSceneRecord $scene, array $removed, array &$pieces): bool
    {
        $changed = false;
        foreach ($removed as $participant) {
            $actorId = $this->entries->actorId($scene, $participant['type'], $participant['id']);
            if ($actorId === null) {
                continue;
            }

            $key = $participant['type'] . ':' . $actorId;
            if (!isset($pieces[$key])) {
                continue;
            }

            $this->pieces->delete($pieces[$key]->getId());
            unset($pieces[$key]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Добавляет фигуры новых участников.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<string, array{type: string, id: int}> $added Пришедшие.
     * @param array<string, GamePieceRecord> $pieces Фигуры по ключу.
     *
     * @return bool Были ли изменения.
     *
     * @throws GameInvalidException Если участник недопустим.
     */
    private function add(GameSceneRecord $scene, array $added, array $pieces): bool
    {
        $changed = false;
        foreach ($added as $participant) {
            $entry = $this->entries->resolve($scene, [
                'kind' => $participant['type'],
                'id' => $participant['id'],
            ]);
            $key = $entry['actorKind'] . ':' . $entry['actorId'];
            if (isset($pieces[$key])) {
                $this->refreshGeometry($pieces[$key], $entry);
                continue;
            }

            $this->pieces->add($scene->getId(), $this->entries->fields($entry));
            $changed = true;
        }

        return $changed;
    }

    /**
     * Обновляет геометрию уже существующей фигуры, не трогая позицию.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int} $entry Запись.
     *
     * @return void
     */
    private function refreshGeometry(GamePieceRecord $piece, array $entry): void
    {
        $current = [
            'height' => $piece->getHeight(),
            'radius' => $piece->getRadius(),
            'base' => $piece->getBase(),
        ];
        if (!$this->entries->geometryChanged($entry, $current)) {
            return;
        }

        $this->pieces->updateGeometry($piece->getId(), [
            'height' => $entry['height'],
            'base' => $entry['base'],
            'radius' => $entry['radius'],
        ]);
    }
}
