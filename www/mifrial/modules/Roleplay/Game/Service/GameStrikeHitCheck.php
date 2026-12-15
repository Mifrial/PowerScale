<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Состояние проверки попадания: код, auto-fail, переоценка и сознание.
 */
final class GameStrikeHitCheck
{
    /**
     * Принимает бросок и срезы.
     *
     * @param GameCheckRoll $hitRoll Бросок попадания.
     * @param GameStateScale $scale Шкала упадка.
     *
     * @return void
     */
    public function __construct(
        private readonly GameCheckRoll $hitRoll,
        private readonly GameStateScale $scale,
    ) {
    }

    /**
     * Код единственной живой проверки попадания.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     *
     * @return string Код карточки.
     *
     * @throws GameInvalidException Если карточек нет или их несколько.
     */
    public function findHitCode(int $spaceId, int $rulesRevision): string
    {
        return $this->hitRoll->specs->findHitCode($spaceId, $rulesRevision);
    }

    /**
     * Проверяет auto-fail размерного броска попадания.
     *
     * @param array{base: int, size: int} $roll Размерный бросок.
     *
     * @return bool true, если достигнут минимум боевой проверки.
     */
    public function isHitAutoFail(array $roll): bool
    {
        return $this->hitRoll->isCombatAutoFail($roll);
    }

    /**
     * Переоценивает атаку против сырого пула уклона или готовой трудности.
     *
     * @param array<string, mixed> $attackerRoll Бросок атаки.
     * @param array<string, mixed> $defenderRoll Бросок уклона или готовый {base,size}.
     *
     * @return array<string, mixed> Бросок атаки.
     *
     * @throws GameInvalidException Если трудность битая.
     */
    public function rerate(array $attackerRoll, array $defenderRoll): array
    {
        $difficulty = $defenderRoll;
        if (is_array($defenderRoll['roll'] ?? null) || is_array($defenderRoll['raw'] ?? null)) {
            $difficulty = is_array($defenderRoll['roll'] ?? null) ? $defenderRoll['roll'] : $defenderRoll['raw'];
        }

        if (!is_int($difficulty['base'] ?? null) || !is_int($difficulty['size'] ?? null)) {
            throw new GameInvalidException('Game strike defense roll is invalid');
        }

        return $this->hitRoll->rerate($attackerRoll, $difficulty);
    }

    /**
     * Мёртв ли персонаж.
     *
     * @param CharacterRuleSlice $slice Срез листа участника.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return bool true, если мёртв.
     */
    public function isDead(CharacterRuleSlice $slice, array $sheet): bool
    {
        if (($sheet['dead'] ?? false) === true) {
            return true;
        }

        foreach ($this->scale->effectiveCodes($sheet) as $code) {
            $spec = $this->scale->optionalState($slice, $code);
            if ($spec !== null && $spec->isDeath()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Проверяет, потерял ли персонаж сознание.
     *
     * @param CharacterRuleSlice $slice Срез листа участника.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return bool true, если потерял.
     */
    public function isUnconscious(CharacterRuleSlice $slice, array $sheet): bool
    {
        return $this->scale->hasRole($slice, $sheet, 'unconscious');
    }
}
