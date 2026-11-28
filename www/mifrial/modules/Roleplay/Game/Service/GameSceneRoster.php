<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Состав сцены: персонажи и NPC, выбранные ведущим.
 *
 * Персонаж получает неразмещённую фигуру, NPC — подпись из своего листа.
 * Повторный выбор сохраняет позицию уже созданной фигуры.
 */
final class GameSceneRoster
{
    private const EDITABLE_PHASES = ['draft', 'preparing'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneRosterEntry $entries Разбор пары состава.
     * @param ITransactionRunner $transactionRunner Единица работы.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneRosterEntry $entries,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Заменяет состав сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{kind: string, id: int}> $roster Состав.
     *
     * @return array<int, GamePieceRecord> Фигуры сцены после записи.
     *
     * @throws GameInvalidException Если состав или фаза недопустимы.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setRoster(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        array $roster,
    ): array {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if (!in_array($scene->getStatus(), self::EDITABLE_PHASES, true)) {
            throw new GameInvalidException('Game scene roster is locked');
        }

        $entries = $this->normalize($scene, $roster);

        return $this->transactionRunner->run(
            fn (): array => $this->replace($sceneId, $expectedStateVersion, $entries),
        );
    }

    /**
     * Пишет состав в транзакции.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string}> $entries Состав.
     *
     * @return array<int, GamePieceRecord> Фигуры сцены.
     */
    private function replace(int $sceneId, int $expectedStateVersion, array $entries): array
    {
        $this->scenes->advanceState($sceneId, $expectedStateVersion, []);
        $existing = $this->pieces->findByScene($sceneId);
        $wanted = [];
        foreach ($entries as $entry) {
            $wanted[$entry['actorKind'] . ':' . $entry['actorId']] = true;
        }

        $existingKeys = [];
        foreach ($existing as $piece) {
            $this->removeStale($piece, $wanted);
            $existingKeys[$piece->getActorKind() . ':' . $piece->getActorId()] = true;
        }

        foreach ($entries as $entry) {
            $key = $entry['actorKind'] . ':' . $entry['actorId'];
            if (!isset($existingKeys[$key])) {
                $this->pieces->add($sceneId, $this->entries->fields($entry));
            }
        }

        return $this->pieces->findByScene($sceneId);
    }

    /**
     * Удаляет фигуру, которой больше нет в составе.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<string, true> $wanted Нужные пары.
     *
     * @return void
     */
    private function removeStale(GamePieceRecord $piece, array $wanted): void
    {
        if ($piece->getActorKind() === null || $piece->getActorId() === null) {
            return;
        }

        $key = $piece->getActorKind() . ':' . $piece->getActorId();
        if (!isset($wanted[$key])) {
            $this->pieces->delete($piece->getId());
        }
    }

    /**
     * Проверяет и разворачивает состав.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, mixed> $roster Состав.
     *
     * @return array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string}> Записи.
     *
     * @throws GameInvalidException Если состав недопустим.
     */
    private function normalize(GameSceneRecord $scene, array $roster): array
    {
        if (!array_is_list($roster)) {
            throw new GameInvalidException('Game scene roster is invalid');
        }

        $entries = [];
        $seen = [];
        foreach ($roster as $entry) {
            $resolved = $this->entries->resolve($scene, $entry);
            $key = $resolved['actorKind'] . ':' . $resolved['actorId'];
            if (isset($seen[$key])) {
                throw new GameInvalidException('Game scene roster is duplicated');
            }

            $seen[$key] = true;
            $entries[] = $resolved;
        }

        return $entries;
    }
}
