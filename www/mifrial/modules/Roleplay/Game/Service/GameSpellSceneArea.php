<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Dto\GameStrikeSceneContext;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

/**
 * Проверка набора целей площадного заклинания по конусу сцены.
 *
 * Клиент присылает цели и направление оси конуса, сервер пересчитывает конус по
 * фигурам. Игрок должен прислать весь набор, ведущий может снять цель, но не
 * добавить.
 */
final class GameSpellSceneArea
{
    /**
     * Создаёт проверку площади.
     *
     * @param GameStrikeSceneConditions $conditions Дистанция и линия по сцене.
     * @param GameSpellAreaGeometry $geometry Геометрия конуса.
     * @param GameSpellAreaSize $sizes Размер площади.
     * @param GameSceneRosterEntry $roster Пары состава и фигур.
     * @param SceneUnits $units Перевод единиц сцены.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeSceneConditions $conditions,
        private readonly GameSpellAreaGeometry $geometry,
        private readonly GameSpellAreaSize $sizes,
        private readonly GameSceneRosterEntry $roster,
        private readonly SceneUnits $units,
    ) {
    }

    /**
     * Сверяет цель каста с конусом сцены.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     * @param bool $canOverride Ведущий может снять цель.
     *
     * @return void
     *
     * @throws GameInvalidException Если набор не совпал или сцена недоступна.
     */
    public function assertTargets(
        GameRecord $game,
        GameBattleRecord $battle,
        GameSpellCastPrepared $prepared,
        bool $canOverride,
    ): void {
        if ($prepared->spell->getSpell()->getTargeting() !== 'area') {
            return;
        }

        $context = $this->context($game, $battle);
        if ($context === null) {
            return;
        }

        $size = $this->sizes->resolve($prepared);
        if ($size === null) {
            throw new GameInvalidException('Game spell area is unavailable: area_size');
        }

        $caster = ['type' => $prepared->casterKind, 'id' => $prepared->casterId];
        $expected = $this->getTargets(
            $context,
            $caster,
            $size,
            $battle->getTurnOrder(),
            $prepared->areaDirection,
        );
        $this->assertSet($this->keysOf($prepared->targets), $expected, $canOverride);
    }

    /**
     * Ожидаемые цели конуса.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     * @param DimensionalNumber $size Размер конуса в ипари.
     * @param array<int, array<string, mixed>>|null $turnOrder Состав боя.
     * @param int|null $areaDirection Направление оси конуса; null — взгляд кастера.
     *
     * @return list<string> Ключи `type:id`.
     *
     * @throws GameInvalidException Если ось конуса вышла за фронтальную арку.
     */
    public function getTargets(
        GameStrikeSceneContext $context,
        array $caster,
        DimensionalNumber $size,
        ?array $turnOrder,
        ?int $areaDirection = null,
    ): array {
        $scene = $context->getScene();
        if ($scene === null) {
            return [];
        }

        $casterPiece = $this->pieceOf($context, $scene, $caster);
        if ($casterPiece === null || !$casterPiece->isPlaced() || $casterPiece->getBoardId() === null) {
            return [];
        }

        $axis = $this->directionOf($casterPiece, $areaDirection);
        $length = $this->units->fromIpari($size, $scene->getResolution());
        $keys = [];
        foreach ($turnOrder ?? [] as $entry) {
            $side = $this->side($entry);
            if ($side === null || $side === $caster) {
                continue;
            }

            if ($this->isTarget($context, $scene, $casterPiece, $caster, $side, $length, $axis)) {
                $keys[] = $side['type'] . ':' . $side['id'];
            }
        }

        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * Набор допустим: игрок — точный, ведущий — подмножество.
     *
     * @param list<string> $actual Присланные ключи.
     * @param list<string> $expected Ожидаемые ключи.
     * @param bool $canOverride Ведущий может снять цель.
     *
     * @return bool true, если набор допустим.
     */
    public function isAllowedSet(array $actual, array $expected, bool $canOverride): bool
    {
        if ($actual === [] || array_diff($actual, $expected) !== []) {
            return false;
        }

        return $canOverride || $actual === $expected;
    }

    /**
     * Направление оси конуса с проверкой фронтальной арки.
     *
     * @param GamePieceRecord $casterPiece Фигура кастера.
     * @param int|null $areaDirection Направление оси; null — взгляд кастера.
     *
     * @return int Направление оси, градусы.
     *
     * @throws GameInvalidException Если ось вышла за передний сектор взгляда.
     */
    private function directionOf(GamePieceRecord $casterPiece, ?int $areaDirection): int
    {
        if ($areaDirection === null) {
            return $casterPiece->getFacing();
        }

        if (!$this->geometry->isDirectionAllowed($casterPiece->getFacing(), $areaDirection)) {
            throw new GameInvalidException('Game spell area direction is outside the front arc');
        }

        return $areaDirection;
    }

    /**
     * Сверяет фактический набор с ожидаемым.
     *
     * @param list<string> $actual Присланные ключи.
     * @param list<string> $expected Ожидаемые ключи.
     * @param bool $canOverride Ведущий может снять цель.
     *
     * @return void
     *
     * @throws GameInvalidException Если набор пуст, лишний или неполный.
     */
    private function assertSet(array $actual, array $expected, bool $canOverride): void
    {
        if ($actual === []) {
            throw new GameInvalidException('Game spell area targets are required');
        }

        if ($this->isAllowedSet($actual, $expected, $canOverride)) {
            return;
        }

        if (array_diff($actual, $expected) !== []) {
            throw new GameInvalidException('Game spell area targets are outside the cone');
        }

        throw new GameInvalidException('Game spell area targets do not match the scene');
    }

    /**
     * Цель в конусе и с чистой линией.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $casterPiece Фигура кастера.
     * @param array{type: string, id: int} $caster Кастер.
     * @param array{type: string, id: int} $side Цель.
     * @param int $length Длина конуса в единицах.
     * @param int $axis Направление оси конуса, градусы.
     *
     * @return bool true, если цель попадает.
     */
    private function isTarget(
        GameStrikeSceneContext $context,
        GameSceneRecord $scene,
        GamePieceRecord $casterPiece,
        array $caster,
        array $side,
        int $length,
        int $axis,
    ): bool {
        $piece = $this->pieceOf($context, $scene, $side);
        if ($piece === null || !$piece->isPlaced() || $piece->getBoardId() === null || $piece->isHidden()) {
            return false;
        }

        if ($piece->getBoardId() !== $casterPiece->getBoardId()) {
            return false;
        }

        $targetX = $piece->getX();
        $targetY = $piece->getY();
        $casterX = $casterPiece->getX();
        $casterY = $casterPiece->getY();
        if ($targetX === null || $targetY === null || $casterX === null || $casterY === null) {
            return false;
        }

        if (!$this->geometry->isInside($casterX, $casterY, $axis, $targetX, $targetY, $length)) {
            return false;
        }

        return $this->conditions->resolve($context, $caster, $side)['distance'] !== null;
    }

    /**
     * Фигура сцены по стороне боя.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $side Сторона.
     *
     * @return GamePieceRecord|null Фигура или null.
     */
    private function pieceOf(GameStrikeSceneContext $context, GameSceneRecord $scene, array $side): ?GamePieceRecord
    {
        $actorId = $this->roster->actorId($scene, $side['type'], $side['id']);
        if ($actorId === null) {
            return null;
        }

        foreach ($context->getPieces() as $piece) {
            if ($piece->getActorKind() === $side['type'] && $piece->getActorId() === $actorId) {
                return $piece;
            }
        }

        return null;
    }

    /**
     * Ключи сторон каста.
     *
     * @param array<int, array<string, mixed>> $targets Цели.
     *
     * @return list<string> Ключи `type:id`.
     */
    private function keysOf(array $targets): array
    {
        $keys = [];
        foreach ($targets as $target) {
            $type = $target['type'] ?? null;
            $id = $target['id'] ?? null;
            if (is_string($type) && is_int($id)) {
                $keys[] = $type . ':' . $id;
            }
        }

        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * Контекст проверяемой сцены или null, если площадь не проверяется.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     *
     * @return GameStrikeSceneContext|null Контекст или null.
     *
     * @throws GameInvalidException Если бой ссылается на чужую сцену.
     */
    private function context(GameRecord $game, GameBattleRecord $battle): ?GameStrikeSceneContext
    {
        $context = $this->conditions->prepare($game->getId(), $battle->getId());
        $scene = $context->getScene();
        if ($scene === null) {
            if ($context->getReason() === 'no_scene') {
                return null;
            }

            throw new GameInvalidException('Game spell area is unavailable: ' . $context->getReason());
        }

        if ($scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED) {
            return null;
        }

        if ($context->getReason() !== null) {
            throw new GameInvalidException('Game spell area is unavailable: ' . $context->getReason());
        }

        return $context;
    }

    /**
     * Сторона боя из массива.
     *
     * @param mixed $value Значение.
     *
     * @return array{type: string, id: int}|null Сторона или null.
     */
    private function side(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $type = $value['type'] ?? null;
        $id = $value['id'] ?? null;
        if (($type !== 'character' && $type !== 'npc') || !is_int($id) || $id < 1) {
            return null;
        }

        return ['type' => $type, 'id' => $id];
    }
}
