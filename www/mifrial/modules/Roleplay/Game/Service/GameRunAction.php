<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Единый вход действий: карточка, удар и рана.
 */
final class GameRunAction
{
    /**
     * Создаёт диспетчер.
     *
     * @param GameRunActionBody $body Разбор конверта.
     * @param GameRunActionDeclare $declare Карточки, реакция и рана.
     * @param GameRunActionStrikeDeclare $strikes Удар.
     * @param GameRunActionRespond $respond Ответ защитой.
     * @param GameRunActionSpellPhase $spellPhase Фазы отложенного каста.
     * @param GameMovementState $movement Скорость боя.
     *
     * @return void
     */
    public function __construct(
        private readonly GameRunActionBody $body,
        private readonly GameRunActionDeclare $declare,
        private readonly GameRunActionStrikeDeclare $strikes,
        private readonly GameRunActionRespond $respond,
        private readonly GameRunActionSpellPhase $spellPhase,
        private readonly GameMovementState $movement,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param int $battleId Бой.
     * @param string $idempotencyKey Ключ повтора.
     * @param int $expectedVersion Версия боя.
     * @param array<string, mixed> $action Конверт.
     *
     * @return array<string, mixed> Нормализованный итог.
     *
     * @throws \Mifrial\Core\Kernel\Exception\ActionException AUTH_DENIED или INVALID_PARAMS.
     * @throws \Mifrial\Roleplay\Game\Exception\GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если действие отвергнуто.
     */
    public function run(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        int $battleId,
        string $idempotencyKey,
        int $expectedVersion,
        array $action,
    ): array {
        $parsed = $this->body->parse($action);
        $call = $this->call(
            $parsed,
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $battleId,
            $idempotencyKey,
            $expectedVersion,
        );

        $result = $this->dispatch($parsed, $call);
        $this->recordSpeed($parsed, $call);

        return $result;
    }

    /**
     * Обнуляет скорость акторов действия без движения.
     *
     * @param array<string, mixed> $parsed Разбор.
     * @param GameRunActionCall $call Снимок вызова.
     *
     * @return void
     */
    private function recordSpeed(array $parsed, GameRunActionCall $call): void
    {
        if (
            ($parsed['context']['movement'] ?? null) !== null
            || ($parsed['context']['turn'] ?? null) !== null
            || ($parsed['context']['movementBatch'] ?? null) !== null
        ) {
            return;
        }

        foreach ($this->speedActors($parsed) as $actor) {
            $this->movement->recordZero($call->battleId, $actor['type'] . ':' . $actor['id']);
        }
    }

    /**
     * Акторы, чью скорость заменяет действие.
     *
     * @param array<string, mixed> $parsed Разбор.
     *
     * @return list<array{type: string, id: int}> Акторы.
     */
    private function speedActors(array $parsed): array
    {
        $actor = $parsed['actor'];
        if (is_array($actor) && is_string($actor['type'] ?? null) && is_int($actor['id'] ?? null)) {
            return [['type' => $actor['type'], 'id' => $actor['id']]];
        }

        if ($parsed['phase'] !== 'respond') {
            return [];
        }

        $actors = [];
        foreach (is_array($parsed['context']['defenses'] ?? null) ? $parsed['context']['defenses'] : [] as $defense) {
            $target = is_array($defense) ? ($defense['target'] ?? null) : null;
            if (!is_array($target) || !is_string($target['type'] ?? null) || !is_int($target['id'] ?? null)) {
                continue;
            }

            $actors[$target['type'] . ':' . $target['id']] = ['type' => $target['type'], 'id' => $target['id']];
        }

        return array_values($actors);
    }

    /**
     * Выбирает сценарий по фазе и виду.
     *
     * @param array<string, mixed> $parsed Разбор.
     * @param GameRunActionCall $call Снимок вызова.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если актор не объявлен.
     */
    private function dispatch(array $parsed, GameRunActionCall $call): array
    {
        if ($parsed['phase'] === 'respond') {
            return $this->respond->resolve($parsed, $call);
        }

        if ($parsed['phase'] === 'resolve' || $parsed['phase'] === 'abort') {
            if ($parsed['kind'] !== 'spell') {
                throw new GameInvalidException('Game action phase is invalid');
            }

            return $parsed['phase'] === 'resolve'
                ? $this->spellPhase->resolve($parsed, $call)
                : $this->spellPhase->abort($parsed, $call);
        }

        if ($parsed['phase'] === 'chain' || $parsed['phase'] === 'chainStop') {
            if ($parsed['kind'] !== 'spell') {
                throw new GameInvalidException('Game action phase is invalid');
            }

            return $parsed['phase'] === 'chain'
                ? $this->spellPhase->chain($parsed, $call)
                : $this->spellPhase->chainStop($parsed, $call);
        }

        if ($parsed['actor'] === null) {
            throw new GameInvalidException('Game action actor is invalid');
        }

        return $parsed['kind'] === 'strike'
            ? $this->strikes->declare($parsed, $call)
            : $this->declare->declare($parsed, $call);
    }

    /**
     * Снимает вызов в неизменяемый снимок.
     *
     * @param array<string, mixed> $parsed Разбор.
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право.
     * @param bool $viewAll Право.
     * @param int $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedVersion Версия.
     *
     * @return GameRunActionCall Снимок.
     */
    private function call(
        array $parsed,
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        int $battleId,
        string $idempotencyKey,
        int $expectedVersion,
    ): GameRunActionCall {
        return new GameRunActionCall(
            $parsed,
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $battleId,
            $idempotencyKey,
            $expectedVersion,
        );
    }
}
