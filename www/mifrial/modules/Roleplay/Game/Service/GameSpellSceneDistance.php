<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Dto\GameStrikeSceneContext;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Дистанция заклинания по проверяемой сцене.
 *
 * Одиночная цель, цели взрыва отклонения и прыжок цепи берут метрику из тех
 * же фигур, что и удар. Без сцены и в свободной сцене дистанцию ведёт клиент.
 */
final class GameSpellSceneDistance
{
    /**
     * Создаёт расчёт.
     *
     * @param GameStrikeSceneConditions $conditions Дистанция по сцене.
     * @param GameSpellCastDistance $distance Разбор размерной дистанции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeSceneConditions $conditions,
        private readonly GameSpellCastDistance $distance,
    ) {
    }

    /**
     * Подставляет сценную дистанцию одиночной цели.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $body Тело каста.
     *
     * @return array<string, mixed> Тело с дистанцией или без изменений.
     *
     * @throws GameInvalidException Если сцена есть, а метрики нет.
     */
    public function apply(GameRecord $game, GameBattleRecord $battle, array $body): array
    {
        $actor = $this->side($body['actor'] ?? null);
        $target = $this->side($body['target'] ?? null);
        if ($actor === null || $target === null) {
            return $body;
        }

        $context = $this->context($game, $battle);
        if ($context === null) {
            return $body;
        }

        $resolution = $this->conditions->resolve($context, $actor, $target);
        if ($resolution['distance'] === null) {
            throw new GameInvalidException('Game spell distance is unavailable: ' . $resolution['reason']);
        }

        $body['distance'] = $resolution['distance'];
        $body['distanceIpari'] = $this->distance->document($resolution['distance'])->toInteger();

        return $body;
    }

    /**
     * Пересчитывает дистанции целей взрыва отклонения.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     * @param array<string, mixed> $body Тело разрешения.
     *
     * @return array<string, mixed> Тело с дистанциями.
     *
     * @throws GameInvalidException Если сцена есть, а метрики цели нет.
     */
    public function applyBurst(
        GameRecord $game,
        GameBattleRecord $battle,
        GameSpellCastPrepared $prepared,
        array $body,
    ): array {
        $rows = $body['burstTargets'] ?? null;
        if (!is_array($rows)) {
            return $body;
        }

        $context = $this->context($game, $battle);
        if ($context === null) {
            return $body;
        }

        $caster = ['type' => $prepared->casterKind, 'id' => $prepared->casterId];
        $result = [];
        foreach ($rows as $row) {
            $result[] = is_array($row) ? $this->burstRow($context, $caster, $row) : $row;
        }

        $body['burstTargets'] = $result;

        return $body;
    }

    /**
     * Пересчитывает дистанцию прыжка цепи.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $chain Состояние цепи.
     * @param array<string, mixed> $target Цель прыжка.
     *
     * @return array<string, mixed> Цель с дистанцией.
     *
     * @throws GameInvalidException Если сцена есть, а метрики нет.
     */
    public function applyChain(
        GameRecord $game,
        GameBattleRecord $battle,
        array $chain,
        array $target,
    ): array {
        $from = $this->sideFromKey($chain['lastKey'] ?? null);
        $to = $this->side($target);
        if ($from === null || $to === null) {
            return $target;
        }

        $context = $this->context($game, $battle);
        if ($context === null) {
            return $target;
        }

        $resolution = $this->conditions->resolve($context, $from, $to);
        if ($resolution['distance'] === null) {
            throw new GameInvalidException('Game spell distance is unavailable: ' . $resolution['reason']);
        }

        $target['distance'] = $resolution['distance'];
        $target['distanceIpari'] = $this->distance->document($resolution['distance'])->toInteger();

        return $target;
    }

    /**
     * Строка взрыва с дистанцией от кастера.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     * @param array<string, mixed> $row Строка цели.
     *
     * @return array<string, mixed> Строка с дистанцией.
     *
     * @throws GameInvalidException Если метрики цели нет.
     */
    private function burstRow(GameStrikeSceneContext $context, array $caster, array $row): array
    {
        $side = $this->side($row);
        if ($side === null) {
            return $row;
        }

        if ($side === $caster) {
            $row['distanceIpari'] = 0;
            $row['distance'] = new DimensionalNumber(0, 0);

            return $row;
        }

        $resolution = $this->conditions->resolve($context, $caster, $side);
        if ($resolution['distance'] === null) {
            throw new GameInvalidException('Game spell distance is unavailable: ' . $resolution['reason']);
        }

        $distance = $this->distance->document($resolution['distance']);
        $row['distanceIpari'] = $distance->toInteger();
        $row['distance'] = $distance;

        return $row;
    }

    /**
     * Контекст проверяемой сцены или null, если сцена дистанцией не владеет.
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

            throw new GameInvalidException('Game spell distance is unavailable: ' . $context->getReason());
        }

        if ($scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED) {
            return null;
        }

        if ($context->getReason() !== null) {
            throw new GameInvalidException('Game spell distance is unavailable: ' . $context->getReason());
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

    /**
     * Сторона боя из ключа `type:id`.
     *
     * @param mixed $value Ключ.
     *
     * @return array{type: string, id: int}|null Сторона или null.
     */
    private function sideFromKey(mixed $value): ?array
    {
        if (!is_string($value)) {
            return null;
        }

        $parts = explode(':', $value, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[1])) {
            return null;
        }

        return $this->side(['type' => $parts[0], 'id' => (int) $parts[1]]);
    }
}
