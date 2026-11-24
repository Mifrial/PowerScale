<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Service\StateDeclineGroup;

/**
 * Чтение шкалы decline: коды исходов, ранги и текущий ранг по листу.
 */
final class GameStateScale
{
    /**
     * Ранги ролей исхода.
     */
    private const ROLES = [
        'weakness' => 1,
        'disabled' => 2,
        'unconscious' => 3,
    ];

    /**
     * Коды исходов проверки.
     *
     * @param CheckSpec $check Проверка.
     *
     * @return list<string> Коды.
     */
    public function codes(CheckSpec $check): array
    {
        $codes = [];
        foreach ($check->getOutcomes() as $outcome) {
            $code = $outcome->getStateRuleCode();
            if ($code !== null) {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Ранг состояния по роли исхода или null, если это не упадок.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string|null $code Код состояния.
     *
     * @return int|null Ранг или null.
     */
    public function rankOf(CharacterRuleSlice $slice, ?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }

        return StateDeclineGroup::index($this->checksOf($slice))->rankOfState($code);
    }

    /**
     * Ранг кода среди исходов проверки.
     *
     * @param CheckSpec $check Проверка.
     * @param string $code Код состояния.
     *
     * @return int|null Ранг или null.
     */
    public function rankInCheck(CheckSpec $check, string $code): ?int
    {
        return StateDeclineGroup::index([$check])->rankOfState($code);
    }

    /**
     * Верхний ранг исходов проверки.
     *
     * @param CheckSpec $check Проверка.
     *
     * @return int Ранг или 0.
     */
    public function topRank(CheckSpec $check): int
    {
        return StateDeclineGroup::index([$check])->topRank();
    }

    /**
     * Текущий ранг шкалы по листу.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param CheckSpec $check Проверка.
     *
     * @return int|null Ранг или null.
     *
     * @throws GameInvalidException Если лист битый.
     */
    public function current(array $sheet, CheckSpec $check): ?int
    {
        if ($check->getOutcomes() === []) {
            return null;
        }

        return $this->currentByOutcome($check, $sheet);
    }

    /**
     * Состояние по коду или null.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код.
     *
     * @return StateSpec|null Состояние.
     */
    public function optionalState(CharacterRuleSlice $slice, string $code): ?StateSpec
    {
        $rule = $slice->findLive($code);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();

        return $spec instanceof StateSpec ? $spec : null;
    }

    /**
     * Есть ли на листе состояние с ролью упадка.
     *
     * Читает effective-строки (`stateFields`), поэтому подавленное и младшее
     * состояние не считается. Ревизии без `outcomes` падают на старые флаги.
     *
     * @param CharacterRuleSlice $slice Срез листа.
     * @param array<string, mixed> $sheet Лист.
     * @param string $role Роль: weakness, disabled или unconscious.
     *
     * @return bool true, если состояние роли есть.
     */
    public function hasRole(CharacterRuleSlice $slice, array $sheet, string $role): bool
    {
        $rank = self::ROLES[$role] ?? null;
        if ($rank === null) {
            return false;
        }

        $group = StateDeclineGroup::index($this->checksOf($slice));
        foreach ($this->effectiveCodes($sheet) as $code) {
            if ($group->rankOfState($code) === $rank) {
                return true;
            }
        }

        return false;
    }

    /**
     * Код верхнего исхода упадка в ревизии.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return string|null Код или null, если упадка нет.
     */
    public function topCode(CharacterRuleSlice $slice): ?string
    {
        return StateDeclineGroup::index($this->checksOf($slice))->top();
    }

    /**
     * Коды effective-строк листа.
     *
     * У посчитанного листа есть `stateFields`; сырые строки нужны только
     * читателям, которые ещё не получили проекцию.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, string> Коды.
     *
     * @throws GameInvalidException Если лист битый.
     */
    public function effectiveCodes(array $sheet): array
    {
        $fields = $sheet['stateFields'] ?? null;
        if (is_array($fields)) {
            $codes = [];
            foreach (array_keys($fields) as $code) {
                $codes[] = (string) $code;
            }

            return $codes;
        }

        return $this->stateCodes($sheet);
    }

    /**
     * Коды строк состояний.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, string> Коды.
     *
     * @throws GameInvalidException Если лист битый.
     */
    public function stateCodes(array $sheet): array
    {
        $states = $sheet['states'] ?? [];
        if (!is_array($states)) {
            throw new GameInvalidException('Game strike sheet is invalid');
        }

        $codes = [];
        foreach ($states as $row) {
            $code = is_array($row) ? ($row['stateRuleCode'] ?? null) : null;
            if (is_string($code) && $code !== '') {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Текущий ранг по кодам исходов проверки.
     *
     * @param CheckSpec $check Проверка.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return int|null Ранг или null.
     *
     * @throws GameInvalidException Если лист битый.
     */
    private function currentByOutcome(CheckSpec $check, array $sheet): ?int
    {
        $byCode = [];
        foreach ($check->getOutcomes() as $outcome) {
            $code = $outcome->getStateRuleCode();
            $rank = $outcome->getRole() === null ? null : (self::ROLES[$outcome->getRole()] ?? null);
            if ($code === null || $rank === null) {
                continue;
            }

            $byCode[$code] = $rank;
        }

        $rank = null;
        foreach ($this->effectiveCodes($sheet) as $code) {
            if (isset($byCode[$code])) {
                $rank = max($rank ?? 0, $byCode[$code]);
            }
        }

        return $rank;
    }

    /**
     * Живые проверки состава.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return array<int, CheckSpec> Проверки.
     */
    private function checksOf(CharacterRuleSlice $slice): array
    {
        $checks = [];
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof CheckSpec && $spec->getOutcomes() !== []) {
                $checks[] = $spec;
            }
        }

        return $checks;
    }
}
