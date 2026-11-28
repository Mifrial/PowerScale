<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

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
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneRosterEntry $entries,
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

        $pieces = $this->pieceIds($scene->getId());
        $changed = $this->remove($scene, $removed, $pieces);
        $changed = $this->add($scene, $added, $pieces) || $changed;
        if ($changed) {
            $this->scenes->advanceState($scene->getId(), $scene->getStateVersion(), []);
        }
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
     * @return array<string, int> Ключ → id фигуры.
     */
    private function pieceIds(int $sceneId): array
    {
        $pieces = [];
        foreach ($this->pieces->findByScene($sceneId) as $piece) {
            $actorKind = $piece->getActorKind();
            $actorId = $piece->getActorId();
            if ($actorKind === null || $actorId === null) {
                continue;
            }

            $pieces[$actorKind . ':' . $actorId] = $piece->getId();
        }

        return $pieces;
    }

    /**
     * Снимает фигуры ушедших участников.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<string, array{type: string, id: int}> $removed Ушедшие.
     * @param array<string, int> $pieces Фигуры по ключу.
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

            $this->pieces->delete($pieces[$key]);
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
     * @param array<string, int> $pieces Фигуры по ключу.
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
                continue;
            }

            $this->pieces->add($scene->getId(), $this->entries->fields($entry));
            $changed = true;
        }

        return $changed;
    }
}
