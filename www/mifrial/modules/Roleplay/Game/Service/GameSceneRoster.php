<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies -- состав, фигуры и журнал одной сцены.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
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
    private const EDITABLE_PHASES = ['draft', 'preparing', 'active'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneRosterEntry $entries Разбор пары состава.
     * @param ITransactionRunner $transactionRunner Единица работы.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameScenePieceOwners $owners Владельцы строк персонажей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneRosterEntry $entries,
        private readonly ITransactionRunner $transactionRunner,
        private readonly GameSceneMutator $mutator,
        private readonly GameScenePieceOwners $owners,
    ) {
    }

    /**
     * Заменяет состав сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{kind: string, id: int}> $roster Состав.
     * @param string|null $idempotencyKey Ключ клиента или null.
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
        ?string $idempotencyKey = null,
    ): array {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if (!in_array($scene->getStatus(), self::EDITABLE_PHASES, true)) {
            throw new GameInvalidException('Game scene roster is locked');
        }

        $entries = $this->normalize($scene, $roster);
        $before = $this->pieces->findByScene($sceneId);
        $after = $this->transactionRunner->run(
            fn (): array => $this->replace($sceneId, $expectedStateVersion, $entries),
        );
        $this->announce($sceneId, $before, $after, $idempotencyKey);

        return $after;
    }

    /**
     * Пишет изменение состава в журнал сцены.
     *
     * @param int $sceneId Сцена.
     * @param array<int, GamePieceRecord> $before Фигуры до записи.
     * @param array<int, GamePieceRecord> $after Фигуры после записи.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return void
     */
    private function announce(
        int $sceneId,
        array $before,
        array $after,
        ?string $idempotencyKey,
    ): void {
        [$added, $removed] = $this->diff($before, $after);
        $scene = $this->scenes->getById($sceneId);
        $owners = $this->owners->map($scene->getGameId(), [...$added, ...$removed]);
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $sceneId, 'roster' => true],
            GameSceneChange::create($scene, $added, $removed, $owners, roster: true),
        );
    }

    /**
     * Добавленные и снятые фигуры состава.
     *
     * @param array<int, GamePieceRecord> $before Фигуры до записи.
     * @param array<int, GamePieceRecord> $after Фигуры после записи.
     *
     * @return array{0: array<int, GamePieceRecord>, 1: array<int, GamePieceRecord>} Части.
     */
    private function diff(array $before, array $after): array
    {
        $beforeById = [];
        foreach ($before as $piece) {
            $beforeById[$piece->getId()] = $piece;
        }

        $afterIds = [];
        $added = [];
        foreach ($after as $piece) {
            $afterIds[$piece->getId()] = true;
            if (!isset($beforeById[$piece->getId()])) {
                $added[] = $piece;
            }
        }

        $removed = [];
        foreach ($beforeById as $id => $piece) {
            if (!isset($afterIds[$id])) {
                $removed[] = $piece;
            }
        }

        return [$added, $removed];
    }

    /**
     * Пишет состав в транзакции.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int}> $entries Состав.
     *
     * @return array<int, GamePieceRecord> Фигуры сцены.
     */
    private function replace(int $sceneId, int $expectedStateVersion, array $entries): array
    {
        $this->scenes->advanceState($sceneId, $expectedStateVersion, []);
        $existing = $this->pieces->findByScene($sceneId);
        $wanted = [];
        $byKey = [];
        foreach ($entries as $entry) {
            $key = $entry['actorKind'] . ':' . $entry['actorId'];
            $wanted[$key] = true;
            $byKey[$key] = $entry;
        }

        $existingKeys = [];
        foreach ($existing as $piece) {
            $this->removeStale($piece, $wanted);
            $key = $piece->getActorKind() . ':' . $piece->getActorId();
            $existingKeys[$key] = true;
            if (isset($byKey[$key])) {
                $this->refreshGeometry($piece, $byKey[$key]);
            }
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

    /**
     * Проверяет и разворачивает состав.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, mixed> $roster Состав.
     *
     * @return array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int}> Записи.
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
