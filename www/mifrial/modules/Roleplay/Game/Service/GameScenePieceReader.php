<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;

/**
 * Точечная загрузка фигур сцены для актора.
 *
 * Клиент после SSE-дескриптора просит только изменившиеся id; скрытые фигуры
 * чужих не отдаются. `canMove` считается по фазе и правам, а не клиентом.
 */
final class GameScenePieceReader
{
    /**
     * Виды фигур, входящих в состав сцены.
     */
    private const ROSTER_KINDS = ['character', 'npc'];

    /**
     * Создаёт чтение.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameScenePieceAccess $pieceAccess Права фигур.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneViewAssembler $views JSON-представление.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameScenePieceAccess $pieceAccess,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneViewAssembler $views,
    ) {
    }

    /**
     * Видимые фигуры сцены.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param array<int, int>|null $ids Только эти id или null — все.
     *
     * @return array<int, array<string, mixed>> JSON фигур.
     *
     * @throws \Mifrial\Roleplay\Game\Exception\GameNotFoundException Если сцены нет.
     * @throws \Mifrial\Roleplay\Game\Exception\GameInvalidException Если строка битая.
     */
    public function load(RequestActor $actor, int $sceneId, ?array $ids = null): array
    {
        $scene = $this->access->requireSceneForView($actor, $sceneId);
        $owned = $this->pieceAccess->ownedCharacterIds($scene->getGameId(), $actor->getUserId());
        $records = $ids === null
            ? $this->pieces->findByScene($sceneId)
            : $this->pieces->findBySceneAndIds($sceneId, $ids);

        $views = [];
        foreach ($records as $piece) {
            if (!$this->pieceAccess->canSee($actor, $scene, $piece, $owned)) {
                continue;
            }

            $views[] = $this->views->assemblePiece(
                $piece,
                $this->pieceAccess->canControl($actor, $scene, $piece, $owned),
            );
        }

        return $views;
    }

    /**
     * Видимый состав сцены: персонажи и NPC.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     *
     * @return array<int, array<string, mixed>> JSON фигур состава.
     *
     * @throws \Mifrial\Roleplay\Game\Exception\GameNotFoundException Если сцены нет.
     * @throws \Mifrial\Roleplay\Game\Exception\GameInvalidException Если строка битая.
     */
    public function loadRoster(RequestActor $actor, int $sceneId): array
    {
        return array_values(array_filter(
            $this->load($actor, $sceneId),
            static fn (array $piece): bool => in_array(
                $piece['pieceKind'] ?? null,
                self::ROSTER_KINDS,
                true,
            ),
        ));
    }
}
