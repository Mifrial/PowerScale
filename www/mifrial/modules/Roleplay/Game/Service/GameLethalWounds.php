<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;

/**
 * Проверки смерти: сразу при летальном увечье и в конце хода.
 *
 * Летальные раны ищутся по сырым строкам `sheet.states`, а не по
 * `stateFields`: при `aggregation: max` проекция сливает строки `maim` и
 * оставляет sidecar только первой. Все поиски карточек опциональные —
 * хук конца хода работает и на ревизиях без `maim`/`death`.
 */
final class GameLethalWounds
{
    /**
     * Создаёт проверки смерти.
     *
     * @param GameStrikeConsequenceStates $states Состояния.
     * @param GameCheckRoll $checks Броски.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeConsequenceStates $states,
        private readonly GameCheckRoll $checks,
    ) {
    }

    /**
     * Мёртв ли персонаж.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return bool Признак смерти.
     */
    public function isDead(CharacterRuleSlice $slice, array $sheet): bool
    {
        if (($sheet['dead'] ?? false) === true) {
            return true;
        }

        return $this->states->has($slice, $sheet, 'death');
    }

    /**
     * Худшая летальная рана листа.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array{code: string, spec: StateSpec, strength: int}|null Рана или null.
     */
    public function lethalWound(CharacterRuleSlice $slice, array $sheet): ?array
    {
        $codes = [];
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof StateSpec && $spec->isMaim()) {
                $codes[$rule->getCode()] = $spec;
            }
        }

        if ($codes === []) {
            return null;
        }

        $states = $sheet['states'] ?? null;
        if (!is_array($states)) {
            return null;
        }

        $suppressed = $this->suppressedCodes($sheet);
        $best = null;
        foreach ($states as $row) {
            if (!is_array($row)) {
                continue;
            }

            $code = $row['stateRuleCode'] ?? null;
            $maim = $row['maim'] ?? null;
            $value = $row['value'] ?? null;
            if (
                !is_string($code)
                || !isset($codes[$code])
                || isset($suppressed[$code])
                || !is_array($maim)
                || ($maim['lethal'] ?? false) !== true
                || !is_int($value)
            ) {
                continue;
            }

            if ($best === null || $value > $best['strength']) {
                $best = ['code' => $code, 'spec' => $codes[$code], 'strength' => $value];
            }
        }

        return $best;
    }

    /**
     * Сила худшей летальной раны.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return int|null Сила или null.
     */
    public function lethalStrength(CharacterRuleSlice $slice, array $sheet): ?int
    {
        return $this->lethalWound($slice, $sheet)['strength'] ?? null;
    }

    /**
     * Немедленная проверка смерти после летального увечья.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param StateSpec $maimSpec Карточка увечья.
     * @param int $strength Сила увечья `Y`.
     *
     * @return array{roll: array<string, mixed>|null, died: bool, operations: list<array<string, mixed>>} Итог.
     *
     * @throws GameInvalidException Если карточка смерти битая.
     */
    public function immediate(
        CharacterRuleSlice $slice,
        array $sheet,
        StateSpec $maimSpec,
        int $strength,
    ): array {
        $checkCode = $maimSpec->getDeathCheckCode();
        if ($checkCode === null || $strength <= 0) {
            return ['roll' => null, 'died' => false, 'operations' => []];
        }

        return $this->roll($slice, $sheet, $checkCode, $strength);
    }

    /**
     * Проверка смерти в конце хода по худшей летальной ране.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array{
     *     roll: array<string, mixed>|null,
     *     dead: bool,
     *     died: bool,
     *     operations: list<array<string, mixed>>
     * } Итог.
     *
     * @throws GameInvalidException Если карточка смерти битая.
     */
    public function endOfTurn(CharacterRuleSlice $slice, array $sheet): array
    {
        if ($this->isDead($slice, $sheet)) {
            return ['roll' => null, 'dead' => true, 'died' => false, 'operations' => []];
        }

        $wound = $this->lethalWound($slice, $sheet);
        $checkCode = $wound === null ? null : $wound['spec']->getDeathCheckCode();
        if ($wound === null || $checkCode === null) {
            return ['roll' => null, 'dead' => false, 'died' => false, 'operations' => []];
        }

        $rolled = $this->roll($slice, $sheet, $checkCode, $wound['strength']);

        return [
            'roll' => $rolled['roll'],
            'dead' => $rolled['died'],
            'died' => $rolled['died'],
            'operations' => $rolled['operations'],
        ];
    }

    /**
     * Бросок проверки смерти и операция `dead` при провале.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param string $checkCode Проверка смерти.
     * @param int $strength Сила летальной раны `Y`.
     *
     * @return array{roll: array<string, mixed>, died: bool, operations: list<array<string, mixed>>} Итог.
     *
     * @throws GameInvalidException Если карточка состояния смерти битая.
     */
    private function roll(
        CharacterRuleSlice $slice,
        array $sheet,
        string $checkCode,
        int $strength,
    ): array {
        $rolled = $this->checks->throwWithDifficulty(
            $slice->getSpaceId(),
            $slice->getRevision(),
            $checkCode,
            $sheet,
            ['base' => $strength, 'size' => -1],
        );
        $rolled['label'] = $slice->findLive($checkCode)?->getName() ?? $checkCode;

        $success = $rolled['success'] === true;
        $operations = [];
        if (!$success) {
            $deathCode = $this->states->optionalSingle($slice, 'death');
            if ($deathCode === null) {
                throw new GameInvalidException('Game death state is invalid');
            }

            $operations[] = ['kind' => 'putState', 'stateRuleCode' => $deathCode];
        }

        return ['roll' => $rolled, 'died' => !$success, 'operations' => $operations];
    }

    /**
     * Коды, подавленные проекцией `stateFields`.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, true> Коды.
     */
    private function suppressedCodes(array $sheet): array
    {
        $fields = $sheet['stateFields'] ?? null;
        if (!is_array($fields)) {
            return [];
        }

        $suppressed = [];
        foreach ($fields as $code => $entry) {
            $rows = is_array($entry) ? ($entry['rows'] ?? null) : null;
            if (is_array($rows) && ($rows[0]['suppressed'] ?? false) === true) {
                $suppressed[(string) $code] = true;
            }
        }

        return $suppressed;
    }
}
