<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Сборка фигур сцены: права, поля, NPC и версия состояния — разные порты.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Фигуры сцены: добавление, движение, видимость и удаление.
 *
 * Состав персонажей и NPC меняет `state_version`; позиция и видимость —
 * только `piece.version`. Права проверяет `GameScenePieceAccess`.
 */
final class GameScenePieces
{
    private const ADDABLE_KINDS = ['npc', 'object', 'decor'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameScenePieceAccess $pieceAccess Права фигур.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameScenePlacement $placement Проверка точки.
     * @param GameNpcRepository $npcs NPC игры.
     * @param GameSceneRosterEntry $entries Разбор пары состава.
     * @param ITransactionRunner $transactionRunner Единица работы.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameScenePieceOwners $owners Владельцы строк персонажей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameScenePieceAccess $pieceAccess,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameScenePlacement $placement,
        private readonly GameNpcRepository $npcs,
        private readonly GameSceneRosterEntry $entries,
        private readonly ITransactionRunner $transactionRunner,
        private readonly GameSceneMutator $mutator,
        private readonly GameScenePieceOwners $owners,
    ) {
    }

    // phpcs:enable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

    /**
     * Добавляет NPC, объект или декор и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $pieceKind Вид: npc, object или decor.
     * @param int|null $npcId NPC для `npc`.
     * @param string $label Подпись.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GamePieceRecord Новая фигура.
     *
     * @throws GameInvalidException Если вид, NPC или подпись недопустимы.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function addPiece(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        string $pieceKind,
        ?int $npcId,
        string $label,
        ?string $idempotencyKey = null,
    ): GamePieceRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        $this->assertWritable($scene);
        $fields = $this->pieceFields($scene, $pieceKind, $npcId, $label);

        $sceneAfter = null;
        $piece = $this->transactionRunner->run(
            function () use ($sceneId, $expectedStateVersion, $fields, &$sceneAfter): GamePieceRecord {
                $sceneAfter = $this->scenes->advanceState($sceneId, $expectedStateVersion, []);
                $this->assertUniqueActor($sceneId, $fields);

                return $this->pieces->getById($this->pieces->add($sceneId, $fields));
            },
        );
        if ($sceneAfter instanceof GameSceneRecord) {
            $this->announce($sceneAfter, [$piece], [], $idempotencyKey);
        }

        return $piece;
    }

    /**
     * Снимает фигуру и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $pieceId Фигура.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если удалять нельзя.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function removePiece(
        RequestActor $actor,
        int $pieceId,
        int $expectedStateVersion,
        ?string $idempotencyKey = null,
    ): GameSceneRecord {
        $piece = $this->pieces->getById($pieceId);
        $scene = $this->access->requireSceneForEdit($actor, $piece->getSceneId());
        $this->assertWritable($scene);
        $sceneAfter = $this->transactionRunner->run(
            function () use ($piece, $expectedStateVersion): GameSceneRecord {
                $updated = $this->scenes->advanceState($piece->getSceneId(), $expectedStateVersion, []);
                $this->pieces->delete($piece->getId());

                return $updated;
            },
        );
        $this->announce($sceneAfter, [], [$piece], $idempotencyKey);

        return $sceneAfter;
    }

    /**
     * Двигает фигуру и поднимает её версию.
     *
     * @param RequestActor $actor Актор.
     * @param int $pieceId Фигура.
     * @param int $expectedPieceVersion Версия фигуры у клиента.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int|null $facing Поворот или null — сохранить прежний.
     * @param int|null $surfaceLevel Уровень поверхности или null — сохранить прежний.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GamePieceRecord Фигура после записи.
     *
     * @throws GameInvalidException Если поле или координаты недопустимы.
     * @throws GameSceneConflictException Если версия фигуры устарела.
     */
    public function movePiece(
        RequestActor $actor,
        int $pieceId,
        int $expectedPieceVersion,
        int $boardId,
        int $x,
        int $y,
        ?int $facing = null,
        ?int $surfaceLevel = null,
        ?string $idempotencyKey = null,
    ): GamePieceRecord {
        $piece = $this->pieces->getById($pieceId);
        $scene = $this->access->requireSceneForView($actor, $piece->getSceneId());
        $this->assertWritable($scene);
        if ($scene->getBattlegroundPolicy() === GameScenePolicy::ASSISTED && $scene->getStatus() === 'active') {
            throw new GameInvalidException('Game scene piece move is unavailable in assisted scene');
        }

        $owned = $this->pieceAccess->ownedCharacterIds($scene->getGameId(), $actor->getUserId());
        $this->pieceAccess->assertControl($actor, $scene, $piece, $owned);
        $isMaster = $this->pieceAccess->isMaster($actor, $scene);
        $level = $surfaceLevel ?? $piece->getSurfaceLevel();
        $this->placement->assertPlaceable($scene, $piece, $boardId, $x, $y, $level, $isMaster);

        $updated = $this->pieces->updateVersioned($pieceId, $expectedPieceVersion, [
            'board_id' => $boardId,
            'x' => $x,
            'y' => $y,
            'surface_level' => $level,
            'facing' => $facing ?? $piece->getFacing(),
            'is_placed' => true,
        ]);
        $this->announce($scene, [$updated], [], $idempotencyKey);

        return $updated;
    }

    /**
     * Скрывает или показывает фигуру и поднимает её версию.
     *
     * @param RequestActor $actor Актор.
     * @param int $pieceId Фигура.
     * @param int $expectedPieceVersion Версия фигуры у клиента.
     * @param bool $isHidden Скрыть ли.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GamePieceRecord Фигура после записи.
     *
     * @throws GameSceneConflictException Если версия фигуры устарела.
     */
    public function setVisibility(
        RequestActor $actor,
        int $pieceId,
        int $expectedPieceVersion,
        bool $isHidden,
        ?string $idempotencyKey = null,
    ): GamePieceRecord {
        $piece = $this->pieces->getById($pieceId);
        $scene = $this->access->requireSceneForView($actor, $piece->getSceneId());
        $this->assertWritable($scene);
        $owned = $this->pieceAccess->ownedCharacterIds($scene->getGameId(), $actor->getUserId());
        $this->pieceAccess->assertVisibility($actor, $scene, $piece, $owned);

        $updated = $this->pieces->updateVersioned($pieceId, $expectedPieceVersion, [
            'is_hidden' => $isHidden,
        ]);
        $this->announce($scene, [$updated], [], $idempotencyKey);

        return $updated;
    }

    /**
     * Фигуры сцены, которые получает актор.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     */
    public function visiblePieces(RequestActor $actor, int $sceneId): array
    {
        $scene = $this->access->requireSceneForView($actor, $sceneId);
        $owned = $this->pieceAccess->ownedCharacterIds($scene->getGameId(), $actor->getUserId());
        $visible = [];
        foreach ($this->pieces->findByScene($sceneId) as $piece) {
            if ($this->pieceAccess->canSee($actor, $scene, $piece, $owned)) {
                $visible[] = $piece;
            }
        }

        return $visible;
    }

    /**
     * Пишет изменение фигур в журнал сцены.
     *
     * @param GameSceneRecord $scene Сцена после записи.
     * @param array<int, GamePieceRecord> $pieces Добавленные или изменённые.
     * @param array<int, GamePieceRecord> $removed Снятые.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return void
     */
    private function announce(
        GameSceneRecord $scene,
        array $pieces,
        array $removed,
        ?string $idempotencyKey,
    ): void {
        $all = [...array_values($pieces), ...array_values($removed)];
        $owners = $this->owners->map($scene->getGameId(), $all);
        $change = GameSceneChange::create($scene, $pieces, $removed, $owners);
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            $idempotencyKey,
            [
                'sceneId' => $scene->getId(),
                'pieces' => array_map(static fn (GamePieceRecord $piece): int => $piece->getId(), $pieces),
                'removed' => array_map(static fn (GamePieceRecord $piece): int => $piece->getId(), $removed),
            ],
            $change,
        );
    }

    /**
     * В finished сцена только читается.
     *
     * @param GameSceneRecord $scene Сцена.
     *
     * @return void
     *
     * @throws GameInvalidException Если сцена завершена.
     */
    private function assertWritable(GameSceneRecord $scene): void
    {
        if ($scene->getStatus() === 'finished') {
            throw new GameInvalidException('Game scene is finished');
        }
    }

    /**
     * Поля новой фигуры.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param string $pieceKind Вид.
     * @param int|null $npcId NPC.
     * @param string $label Подпись.
     *
     * @return array<string, mixed> Поля.
     *
     * @throws GameInvalidException Если вид или подпись недопустимы.
     */
    private function pieceFields(
        GameSceneRecord $scene,
        string $pieceKind,
        ?int $npcId,
        string $label,
    ): array {
        if (!in_array($pieceKind, self::ADDABLE_KINDS, true)) {
            throw new GameInvalidException('Game piece kind is not addable');
        }

        if (mb_strlen($label) > 255) {
            throw new GameInvalidException('Game piece label is too long');
        }

        $actor = $pieceKind === 'npc'
            ? ['actor_kind' => 'npc', 'actor_id' => $this->npcId($scene, $npcId), 'label' => $label]
            : ['actor_kind' => null, 'actor_id' => null, 'label' => $label];
        $actorName = $actor['label'] === '' && $actor['actor_id'] !== null
            ? $this->npcs->getById($actor['actor_id'])->getName()
            : $actor['label'];

        $geometry = [];
        if ($pieceKind === 'npc' && $actor['actor_id'] !== null) {
            $entry = $this->entries->resolve($scene, ['kind' => 'npc', 'id' => $actor['actor_id']]);
            $geometry = [
                'height' => $entry['height'],
                'base' => $entry['base'],
                'radius' => $entry['radius'],
            ];
        }

        return [
            'piece_kind' => $pieceKind,
            'actor_kind' => $actor['actor_kind'],
            'actor_id' => $actor['actor_id'],
            'label' => $actorName,
        ] + $geometry + [
            'control_mode' => 'master',
            'control_user_ids' => [],
        ];
    }

    /**
     * NPC этой игры.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int|null $npcId NPC.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если NPC не указан или чужой.
     */
    private function npcId(GameSceneRecord $scene, ?int $npcId): int
    {
        if ($npcId === null || $npcId < 1) {
            throw new GameInvalidException('Game piece NPC is required');
        }

        try {
            $npc = $this->npcs->getById($npcId);
        } catch (GameNotFoundException $exception) {
            throw new GameInvalidException('Game piece NPC is not found', $exception);
        }

        if ($npc->getGameId() !== $scene->getGameId()) {
            throw new GameInvalidException('Game piece NPC belongs to another game');
        }

        return $npc->getId();
    }

    /**
     * Не добавляет второго NPC той же строки.
     *
     * @param int $sceneId Сцена.
     * @param array<string, mixed> $fields Поля новой фигуры.
     *
     * @return void
     *
     * @throws GameInvalidException Если NPC уже на сцене.
     */
    private function assertUniqueActor(int $sceneId, array $fields): void
    {
        if (($fields['actor_kind'] ?? null) !== 'npc') {
            return;
        }

        foreach ($this->pieces->findByScene($sceneId) as $piece) {
            if (
                $piece->getActorKind() === 'npc'
                && $piece->getActorId() === $fields['actor_id']
            ) {
                throw new GameInvalidException('Game piece NPC is already on scene');
            }
        }
    }
}
