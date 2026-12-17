<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\ResourceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;

/**
 * Считает операции конца хода одного листа. Лист не пишет.
 */
final class GameTurnTicks
{
    /**
     * Создаёт расчёт.
     *
     * @param GameTurnSheetStates $states Строки листа.
     * @param GameTurnTickStates $tickStates Новый конвейер тиков.
     * @param GameStateIncreaseChecks $increase Проверки прироста.
     * @param GameStrikeConsequenceWill $will Проверка Воли при снижении истощения.
     * @param GameLethalWounds $lethalWounds Проверки смерти.
     *
     * @return void
     */
    public function __construct(
        private readonly GameTurnSheetStates $states,
        private readonly GameTurnTickStates $tickStates,
        private readonly GameStateIncreaseChecks $increase,
        private readonly GameStrikeConsequenceWill $will,
        private readonly GameLethalWounds $lethalWounds,
    ) {
    }

    /**
     * Тики состояний, проверки прироста, DOT, смерть и refill пула хода.
     *
     * @param GameRecord $game Игра.
     * @param CharacterRuleSlice $slice Срез листа.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Выборы участника.
     *
     * @return array{
     *     operations: list<array<string, mixed>>,
     *     rolls: list<array<string, mixed>>,
     *     damage: list<array<string, mixed>>,
     *     dead: bool,
     *     died: bool
     * } Итог.
     *
     * @throws GameInvalidException Если карточка или пул битые.
     */
    public function build(
        GameRecord $game,
        CharacterRuleSlice $slice,
        array $sheet,
        array $choices = [],
    ): array {
        if ($this->lethalWounds->isDead($slice, $sheet)) {
            return ['operations' => [], 'rolls' => [], 'damage' => [], 'dead' => true, 'died' => false];
        }

        $state = $this->tickStates->buildState($slice, $sheet, $choices);
        $operations = $state['operations'];
        $rolls = $state['rolls'];
        $working = $state['working'];
        foreach ($state['increase'] as $code => $change) {
            $gained = $change['after'] - $change['before'];
            if ($gained > 0) {
                $name = $slice->findLive($code)?->getName() ?? $code;
                $rolls[] = [
                    'roll' => ['base' => $gained, 'size' => 0],
                    'text' => $name . ': +' . $gained,
                ];
            }

            $planned = $this->increase->planOnSlice(
                $working->sheet(),
                $slice,
                [$code => $change],
                [],
                [$code],
            );
            if ($planned['operations'] !== []) {
                $working->append($planned['operations']);
                foreach ($planned['operations'] as $operation) {
                    $operations[] = $operation;
                }
            }

            foreach ($planned['rolls'] as $roll) {
                $rolls[] = $roll;
            }
        }

        foreach ($state['decrease'] as $code => $change) {
            $delta = $change['after'] - $change['before'];
            if ($delta >= 0 || !$this->will->hasDecline($slice, $working->sheet())) {
                continue;
            }

            $will = $this->will->forDelta($slice, $working->sheet(), $delta);
            if ($will['roll'] !== null) {
                $label = is_string($will['roll']['label'] ?? null) && $will['roll']['label'] !== ''
                    ? $will['roll']['label']
                    : 'проверка';
                $name = $slice->findLive($code)?->getName() ?? $code;
                $rolls[] = [
                    'roll' => $will['roll'],
                    'text' => 'проходит проверку «' . $label . '» против «' . $name . '» ' . $change['after'] . '.',
                    'verdict' => is_array($will['operation']) ? 'упадок ослабевает.' : null,
                ];
            }

            foreach ($will['operations'] as $operation) {
                $working->append([$operation]);
                $operations[] = $operation;
            }
        }

        $dots = $this->tickStates->buildDots($game, $slice, $working);
        foreach ($dots['operations'] as $operation) {
            $operations[] = $operation;
        }

        foreach ($dots['rolls'] as $roll) {
            $rolls[] = $roll;
        }

        // Остаток повреждений за ход снимается после DOT: иначе урон тика
        // переносится в следующий ход как «накопленные повреждения».
        foreach ($this->remainderOperations($slice, $working->sheet()) as $operation) {
            $operations[] = $operation;
        }

        $lethal = $this->lethalWounds->endOfTurn($slice, $working->sheet());
        if ($lethal['roll'] !== null) {
            $rolls[] = [
                'roll' => $lethal['roll'],
                'text' => $lethal['died'] ? 'Проверка на смерть: смерть.' : 'Проверка на смерть: выживает.',
                'verdict' => $lethal['died'] ? 'смерть' : 'выживает',
            ];
        }

        foreach ($lethal['operations'] as $operation) {
            $working->append([$operation]);
            $operations[] = $operation;
        }

        if (!$lethal['dead']) {
            foreach ($this->refillPhase($slice, $working->sheet()) as $operation) {
                $operations[] = $operation;
            }
        }

        return [
            'operations' => $operations,
            'rolls' => $rolls,
            'damage' => $dots['damage'],
            'dead' => $lethal['dead'],
            'died' => $lethal['died'],
        ];
    }

    /**
     * Ровно одна карточка или ноль. Две и больше — отказ хода.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return int Сколько карточек.
     */
    public function turnRefillCount(CharacterRuleSlice $slice): int
    {
        $count = 0;
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof ResourceSpec && $spec->isTurnRefill()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Ресурс восстанавливается в начале своего хода.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код ресурса.
     *
     * @return bool true, если пул хода.
     */
    private function isTurnRefill(CharacterRuleSlice $slice, string $code): bool
    {
        $rule = $slice->findLive($code);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();

        return $spec instanceof ResourceSpec && $spec->isTurnRefill();
    }

    /**
     * Пул хода: refill единственного ресурса.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return list<array<string, mixed>> Операции.
     *
     * @throws GameInvalidException Если пулов больше одного.
     */
    private function refillPhase(CharacterRuleSlice $slice, array $sheet): array
    {
        $operations = [];
        $pools = $this->turnRefillCount($slice);
        if ($pools > 1) {
            throw new GameInvalidException('Game turn resource is invalid');
        }

        if ($pools === 1) {
            $operation = ['kind' => 'refillTurnResource'];
            $limits = $this->refillLimits($slice, $sheet);
            if ($limits !== []) {
                $operation['limits'] = $limits;
            }

            $operations[] = $operation;
        }

        return $operations;
    }

    /**
     * Потолки пулов хода с учётом наложенных состояний.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист с состояниями.
     *
     * @return array<string, int|array{base: int, size: int}> Потолки по коду ресурса.
     */
    private function refillLimits(CharacterRuleSlice $slice, array $sheet): array
    {
        $rows = $sheet['resources'] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $limits = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $code = $row['ruleCode'] ?? null;
            if (!is_string($code) || !$this->isTurnRefill($slice, $code)) {
                continue;
            }

            $limit = $this->rowLimit($row);
            if ($limit !== null) {
                $limits[$code] = $limit;
            }
        }

        return $limits;
    }

    /**
     * Потолок одной строки ресурса: база и сумма вкладов.
     *
     * @param array<string, mixed> $row Строка ресурса.
     *
     * @return int|array{base: int, size: int}|null Потолок или null.
     */
    private function rowLimit(array $row): int|array|null
    {
        $delta = 0;
        $bonuses = $row['bonuses'] ?? null;
        if (is_array($bonuses)) {
            foreach ($bonuses as $bonus) {
                if (is_array($bonus) && is_int($bonus['delta'] ?? null)) {
                    $delta += $bonus['delta'];
                }
            }
        }

        $base = $row['base'] ?? null;
        if (is_int($base)) {
            return max(0, $base + $delta);
        }

        if (is_array($base) && is_int($base['base'] ?? null) && is_int($base['size'] ?? null)) {
            return ['base' => max(0, $base['base'] + $delta), 'size' => $base['size']];
        }

        return null;
    }

    /**
     * Снятие остатков урона.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function remainderOperations(CharacterRuleSlice $slice, array $sheet): array
    {
        $operations = [];
        foreach ($this->states->rows($sheet) as $row) {
            $code = $row['stateRuleCode'] ?? null;
            $id = $row['id'] ?? null;
            if (!is_string($code) || !is_int($id)) {
                continue;
            }

            $spec = $slice->findLive($code)?->getSpec();
            if ($spec instanceof StateSpec && $spec->isDamageRemainder()) {
                $operations[] = ['kind' => 'removeState', 'id' => $id];
            }
        }

        return $operations;
    }
}
