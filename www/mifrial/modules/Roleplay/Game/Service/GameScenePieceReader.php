<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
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
     * @param GameCharacterRepository $characters Строки персонажей игры.
     * @param GameSceneAppearances $appearances Внешность фигур.
     * @param GameSceneFogViewer $fog Видимость тумана.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameScenePieceAccess $pieceAccess,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneViewAssembler $views,
        private readonly GameCharacterRepository $characters,
        private readonly GameSceneAppearances $appearances,
        private readonly GameSceneFogViewer $fog,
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
        $appearances = $this->appearances->map($scene->getGameId(), $records);
        $visibleInFog = $this->fog->visiblePieceIds($actor, $scene);
        foreach ($records as $piece) {
            if (!$this->pieceAccess->canSee($actor, $scene, $piece, $owned)) {
                continue;
            }

            if ($visibleInFog !== null && !isset($visibleInFog[$piece->getId()])) {
                continue;
            }

            $views[] = $this->views->assemblePiece(
                $piece,
                $this->pieceAccess->canControl($actor, $scene, $piece, $owned),
                $appearances[$piece->getId()] ?? null,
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
        $scene = $this->access->requireSceneForView($actor, $sceneId);
        $roster = array_values(array_filter(
            $this->load($actor, $sceneId),
            static fn (array $piece): bool => in_array(
                $piece['pieceKind'] ?? null,
                self::ROSTER_KINDS,
                true,
            ),
        ));
        $characterIds = $this->characterIds($scene->getGameId());
        foreach ($roster as $index => $piece) {
            $roster[$index]['rosterId'] = $this->rosterId($piece, $characterIds);
        }

        return $roster;
    }

    /**
     * Id Character по id строки `game_character`.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, int> Строка → персонаж.
     */
    private function characterIds(int $gameId): array
    {
        $ids = [];
        foreach ($this->characters->getListByGame($gameId, null) as $record) {
            $ids[$record->getId()] = $record->getCharacterId();
        }

        return $ids;
    }

    /**
     * Id для обратной записи состава.
     *
     * @param array<string, mixed> $piece JSON фигуры.
     * @param array<int, int> $characterIds Строка → персонаж.
     *
     * @return int|null Id или null.
     */
    private function rosterId(array $piece, array $characterIds): ?int
    {
        $actorId = $piece['actorId'] ?? null;
        if (!is_int($actorId)) {
            return null;
        }

        if (($piece['actorKind'] ?? null) === 'npc') {
            return $actorId;
        }

        return $characterIds[$actorId] ?? null;
    }
}
