<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Dto\GameStrikeSceneContext;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;

/**
 * Дистанция удара по сцене боя.
 *
 * Бой со сценой: сервер не доверяет клиентской дистанции, а считает
 * край-край по фигурам. Ручная дистанция остаётся только без сцены или как
 * явный override ведущего.
 */
final class GameStrikeSceneConditions
{
    private readonly GameSceneSurfaceResolver $surfaces;

    /**
     * Создаёт расчёт дистанции.
     *
     * @param GameBattleRepository $battles Бои.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneElementRepository $elements Элементы полей.
     * @param GameSceneRosterEntry $roster Пары состава.
     * @param GameStrikeSceneGeometry $geometry Чистая математика.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBattleRepository $battles,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneElementRepository $elements,
        private readonly GameSceneRosterEntry $roster,
        private readonly GameStrikeSceneGeometry $geometry,
    ) {
        $this->surfaces = new GameSceneSurfaceResolver(new SceneGeometry(new SceneContour()));
    }

    /**
     * Читает бой, сцену, фигуры и элементы один раз на объявление.
     *
     * @param int $gameId Игра.
     * @param int $battleId Бой.
     *
     * @return GameStrikeSceneContext Контекст.
     */
    public function prepare(int $gameId, int $battleId): GameStrikeSceneContext
    {
        $sceneId = $this->battles->find($battleId)?->getSceneId();
        if ($sceneId === null) {
            return GameStrikeSceneContext::unavailable('no_scene');
        }

        $scene = $this->findScene($gameId, $sceneId);
        if ($scene === null) {
            return GameStrikeSceneContext::unavailable('scene_mismatch');
        }

        return $this->contextOf($scene);
    }

    /**
     * Дистанция пары участников.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param array{type: string, id: int} $defender Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    public function resolve(GameStrikeSceneContext $context, array $attacker, array $defender): array
    {
        $scene = $context->getScene();
        if ($context->getReason() !== null || $scene === null) {
            return ['distance' => null, 'reason' => $context->getReason() ?? 'scene_mismatch'];
        }

        return $this->resolvePieces($context, $scene, $attacker, $defender);
    }

    /**
     * Подставляет сценическую дистанцию во все строки удара.
     *
     * @param array<string, mixed> $parsed Разбор конверта.
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param bool $canOverride Ведущий может оставить ручную дистанцию.
     *
     * @return array<string, mixed> Разбор с исправленными условиями.
     *
     * @throws GameInvalidException Если сцена есть, а метрики нет и override не разрешён.
     */
    public function apply(array $parsed, GameStrikeSceneContext $context, bool $canOverride): array
    {
        $strikes = [];
        foreach ($parsed['context']['strikes'] as $strike) {
            $override = ($strike['distanceOverride'] ?? false) === true && $canOverride;
            unset($strike['distanceOverride']);
            $strikes[] = $context->getReason() === 'no_scene' || $override
                ? $strike
                : $this->withSceneDistance($strike, $parsed['actor'], $context);
        }

        $parsed['context']['strikes'] = $strikes;

        return $parsed;
    }

    /**
     * Строка удара с дистанцией со сцены.
     *
     * @param array<string, mixed> $strike Строка удара.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param GameStrikeSceneContext $context Контекст сцены.
     *
     * @return array<string, mixed> Строка удара.
     *
     * @throws GameInvalidException Если метрики нет.
     */
    private function withSceneDistance(array $strike, array $attacker, GameStrikeSceneContext $context): array
    {
        $resolution = $this->resolve($context, $attacker, $strike['target']);
        if ($resolution['distance'] === null) {
            throw new GameInvalidException('Game strike distance is unavailable: ' . $resolution['reason']);
        }

        $strike['conditions'] = (new GameStrikeConditions())
            ->withDistance($strike['conditions'], $resolution['distance']);

        return $strike;
    }

    /**
     * Сцена игры или null, если она чужая.
     *
     * @param int $gameId Игра.
     * @param int $sceneId Сцена боя.
     *
     * @return GameSceneRecord|null Сцена или null.
     */
    private function findScene(int $gameId, int $sceneId): ?GameSceneRecord
    {
        try {
            $scene = $this->scenes->getById($sceneId);
        } catch (GameNotFoundException) {
            return null;
        }

        return $scene->getGameId() === $gameId ? $scene : null;
    }

    /**
     * Контекст загруженной сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     *
     * @return GameStrikeSceneContext Контекст.
     */
    private function contextOf(GameSceneRecord $scene): GameStrikeSceneContext
    {
        $pieces = $this->pieces->findByScene($scene->getId());

        return new GameStrikeSceneContext(
            $scene,
            $pieces,
            $this->elements->findByBoardIds($this->boardIds($pieces)),
            null,
        );
    }

    /**
     * Поля, на которых стоят фигуры сцены.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     *
     * @return array<int, int> Id полей.
     */
    private function boardIds(array $pieces): array
    {
        $boardIds = [];
        foreach ($pieces as $piece) {
            $boardId = $piece->getBoardId();
            if ($boardId !== null) {
                $boardIds[$boardId] = $boardId;
            }
        }

        return array_values($boardIds);
    }

    /**
     * Дистанция по фигурам пары.
     *
     * @param GameStrikeSceneContext $context Контекст.
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param array{type: string, id: int} $defender Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    private function resolvePieces(
        GameStrikeSceneContext $context,
        GameSceneRecord $scene,
        array $attacker,
        array $defender,
    ): array {
        $first = $this->pieceOf($context->getPieces(), $scene, $attacker);
        $second = $this->pieceOf($context->getPieces(), $scene, $defender);
        $reason = $this->reasonFor($first, $second);
        if ($reason !== null || $first === null || $second === null) {
            return ['distance' => null, 'reason' => $reason ?? 'piece_not_found'];
        }

        return $this->distanceOf($scene, $context, $first, $second);
    }

    /**
     * Фигура сцены по стороне боя.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $side Сторона боя.
     *
     * @return GamePieceRecord|null Фигура или null.
     */
    private function pieceOf(array $pieces, GameSceneRecord $scene, array $side): ?GamePieceRecord
    {
        $actorId = $this->roster->actorId($scene, $side['type'], $side['id']);
        if ($actorId === null) {
            return null;
        }

        foreach ($pieces as $piece) {
            if ($piece->getActorKind() === $side['type'] && $piece->getActorId() === $actorId) {
                return $piece;
            }
        }

        return null;
    }

    /**
     * Причина, по которой дистанция недоступна.
     *
     * @param GamePieceRecord|null $first Атакующий.
     * @param GamePieceRecord|null $second Цель.
     *
     * @return string|null Код причины или null.
     */
    private function reasonFor(?GamePieceRecord $first, ?GamePieceRecord $second): ?string
    {
        if ($first === null || $second === null) {
            return 'piece_not_found';
        }

        return $this->boardReason($first, $second);
    }

    /**
     * Причина по размещению и полю.
     *
     * @param GamePieceRecord $first Атакующий.
     * @param GamePieceRecord $second Цель.
     *
     * @return string|null Код причины или null.
     */
    private function boardReason(GamePieceRecord $first, GamePieceRecord $second): ?string
    {
        $firstBoard = $first->getBoardId();
        $secondBoard = $second->getBoardId();
        $placed =
            $first->isPlaced()
            && $second->isPlaced()
            && $firstBoard !== null
            && $secondBoard !== null
            && $first->getX() !== null
            && $first->getY() !== null
            && $second->getX() !== null
            && $second->getY() !== null;
        if (!$placed) {
            return 'piece_not_placed';
        }

        return $firstBoard === $secondBoard ? null : 'different_boards';
    }

    /**
     * Дистанция между размещёнными фигурами одного поля.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GameStrikeSceneContext $context Контекст.
     * @param GamePieceRecord $first Атакующий.
     * @param GamePieceRecord $second Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    private function distanceOf(
        GameSceneRecord $scene,
        GameStrikeSceneContext $context,
        GamePieceRecord $first,
        GamePieceRecord $second,
    ): array {
        $elements = $this->elementsOf($context, (int) $first->getBoardId());
        $firstZ = $this->elevationOf($scene, $elements, $first);
        $secondZ = $this->elevationOf($scene, $elements, $second);
        if ($firstZ === null || $secondZ === null) {
            return ['distance' => null, 'reason' => 'no_surface'];
        }

        $center = $this->geometry->length3d(
            (int) $second->getX() - (int) $first->getX(),
            (int) $second->getY() - (int) $first->getY(),
            $secondZ - $firstZ,
        );
        $units = $this->geometry->units($this->geometry->edge($center, $first->getRadius(), $second->getRadius()));

        return [
            'distance' => $this->geometry->distanceValue($units, $scene->getResolution()),
            'reason' => null,
        ];
    }

    /**
     * Элементы одного поля.
     *
     * @param GameStrikeSceneContext $context Контекст.
     * @param int $boardId Поле.
     *
     * @return array<int, GameSceneElementRecord> Элементы.
     */
    private function elementsOf(GameStrikeSceneContext $context, int $boardId): array
    {
        $elements = [];
        foreach ($context->getElements() as $element) {
            if ($element->getBoardId() === $boardId) {
                $elements[] = $element;
            }
        }

        return $elements;
    }

    /**
     * Отметка поверхности под фигурой.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return int|null Отметка или null.
     */
    private function elevationOf(GameSceneRecord $scene, array $elements, GamePieceRecord $piece): ?int
    {
        return $this->surfaces->elevationAt(
            $elements,
            (int) $piece->getX(),
            (int) $piece->getY(),
            $piece->getSurfaceLevel(),
            $scene->getResolution(),
        );
    }
}
