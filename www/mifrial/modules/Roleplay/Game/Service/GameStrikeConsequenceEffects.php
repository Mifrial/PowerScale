<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Mechanic\Interface\IMechanicHandler;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Сборка операций последствий удара: рана, истощение, Воля, нокаут, увечье.
 */
final class GameStrikeConsequenceEffects
{
    /**
     * Создаёт сборку последствий.
     *
     * @param GameStrikeRules $rules Срез удара.
     * @param GameStrikeConsequenceStates $states Состояния.
     * @param GameStrikeConsequenceRules $calc Расчёты урона.
     * @param GameStrikeConsequenceWill $will Проверки Воли и увечья.
     * @param GameStateDecline $decline Шкала decline.
     * @param GameLethalWounds $lethalWounds Проверки смерти.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeRules $rules,
        private readonly GameStrikeConsequenceStates $states,
        private readonly GameStrikeConsequenceRules $calc,
        private readonly GameStrikeConsequenceWill $will,
        private readonly GameStateDecline $decline,
        private readonly GameLethalWounds $lethalWounds,
    ) {
    }

    /**
     * Список операций цели и узкие исходы бросков.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $sheet Лист цели.
     * @param DimensionalNumber $injury Повреждение.
     * @param int $success РУ.
     * @param array{kind: string, remainder: array{base: int, size: int}, quotient: int} $split Деление обычного урона.
     * @param string|null $damageTypeCode Тип урона.
     * @param bool $knockout Нокаут.
     * @param DimensionalNumber|null $endurance Стойкость.
     * @param bool $internal Внутренняя ли рана.
     * @param CharacterRuleSlice|null $owner Срез листа цели или null — ревизия игры.
     * @param bool $immediateDeath Бросать смерть сразу после летального увечья.
     *
     * @return array{operations: list<array<string, mixed>>, consequence: array<string, mixed>}
     *
     * @throws GameInvalidException Если карточки среза или броски битые.
     */
    public function build(
        GameRecord $game,
        array $sheet,
        DimensionalNumber $injury,
        int $success,
        array $split,
        ?string $damageTypeCode,
        bool $knockout = true,
        ?DimensionalNumber $endurance = null,
        bool $internal = false,
        ?CharacterRuleSlice $owner = null,
        bool $immediateDeath = true,
    ): array {
        $slice = $owner ?? $this->rules->data->ruleSlice($game->getSpaceId(), $game->getRulesRevision());
        $hooks = $damageTypeCode === null ? [] : $this->states->hooks($slice, $damageTypeCode);
        $cutting = $this->calc->cutting($hooks);
        $quotient = $split['quotient'];
        $wound = $cutting === null
            ? 0
            : $this->calc->woundStrength($slice, $sheet, $injury, $endurance, $damageTypeCode);
        $will = $this->willEffect($slice, $sheet, $quotient, $cutting);
        $knockoutEffect = $this->knockoutEffect(
            $hooks,
            $success,
            $injury,
            $slice,
            $sheet,
            $endurance,
            $knockout,
            $will['outcome'],
        );
        $maim = $this->maimEffect(
            $slice,
            $sheet,
            $success,
            $hooks,
            $cutting ? 0 : $quotient,
            $wound,
            $immediateDeath,
        );
        $consequence = $this->consequence(
            $cutting,
            $quotient,
            $split,
            $endurance,
            $wound,
            $will['consequence'],
            $knockoutEffect['unconscious'],
            $maim['maim'],
        );
        $delta = $cutting === null ? $quotient : 0;
        $consequence['exhaustionTotal'] = $this->exhaustionTotal($slice, $sheet, $delta);
        $consequence['states'] = $this->hookStates($slice, $hooks, $quotient);

        return [
            'operations' => $this->operations(
                $slice,
                $split,
                $hooks,
                $quotient,
                $cutting,
                $wound,
                $will,
                $knockoutEffect,
                $maim,
                $internal,
            ),
            'consequence' => $consequence,
        ];
    }

    /**
     * Итоговое истощение цели после прироста.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист цели.
     * @param int $delta Прирост истощения.
     *
     * @return int Итог.
     *
     * @throws GameInvalidException Если состояние истощения битое.
     */
    private function exhaustionTotal(CharacterRuleSlice $slice, array $sheet, int $delta): int
    {
        return $this->states->stored($sheet, $this->states->single($slice, 'exhaustion')) + $delta;
    }

    /**
     * Состояния от хуков типа урона (например, Шок).
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $quotient Частное урона.
     *
     * @return list<array{code: string, name: string, value: int}> Состояния.
     *
     * @throws GameInvalidException Если состояние хука битое.
     */
    private function hookStates(CharacterRuleSlice $slice, array $hooks, int $quotient): array
    {
        $states = [];
        foreach ($hooks as $hook) {
            $amount = $this->states->exhaustion($hook['handler'], $hook['payload'], $quotient);
            if ($amount === null || $amount === 0) {
                continue;
            }

            $code = $this->states->code($hook['payload']);
            $name = $slice->findLive($code)?->getName();
            $states[$code] = [
                'code' => $code,
                'name' => is_string($name) && $name !== '' ? $name : $code,
                'value' => ($states[$code]['value'] ?? 0) + $amount,
            ];
        }

        return array_values($states);
    }

    /**
     * Склеивает операции урона, истощения, Воли, нокаута и увечья.
     *
     * @param array{kind: string, remainder: array{base: int, size: int}, quotient: int} $split Деление урона.
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $quotient Частное урона.
     * @param string|null $cutting Код раны.
     * @param int $wound Сила раны.
     * @param array{operations: list<array<string, mixed>>} $will Операции Воли.
     * @param array{operations: list<array<string, mixed>>} $knockoutEffect Операции нокаута.
     * @param array{operations: list<array<string, mixed>>} $maim Операции увечья.
     * @param bool $internal Внутренняя ли рана.
     *
     * @return list<array<string, mixed>> Операции.
     *
     * @throws GameInvalidException Если хук битый.
     */
    private function operations(
        CharacterRuleSlice $slice,
        array $split,
        array $hooks,
        int $quotient,
        ?string $cutting,
        int $wound,
        array $will,
        array $knockoutEffect,
        array $maim,
        bool $internal = false,
    ): array {
        return array_merge(
            $this->damageOperations($slice, $split, $cutting, $wound, $internal),
            $this->exhaustionOperations($hooks, $quotient),
            $will['operations'],
            $knockoutEffect['operations'],
            $maim['operations'],
        );
    }

    /**
     * Операции раны и обычного урона.
     *
     * @param CharacterRuleSlice $slice Срез листа.
     * @param array{kind: string, remainder: array{base: int, size: int}, quotient: int} $split Деление урона.
     * @param string|null $cutting Код раны.
     * @param int $wound Сила раны.
     * @param bool $internal Внутренняя ли рана.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function damageOperations(
        CharacterRuleSlice $slice,
        array $split,
        ?string $cutting,
        int $wound,
        bool $internal = false,
    ): array {
        $operations = $cutting ? [] : [$split];
        if ($wound > 0 && $cutting !== null) {
            $operation = [
                'kind' => 'putState',
                'stateRuleCode' => $cutting,
                'value' => $wound,
            ];
            $parameters = $this->woundParameters($slice, $cutting, $internal);
            if ($parameters !== []) {
                $operation['parameters'] = $parameters;
            }

            $operations[] = $operation;
        }

        return $operations;
    }

    /**
     * Стартовые параметры раны: только объявленные карточкой.
     *
     * @param CharacterRuleSlice $slice Срез листа.
     * @param string $code Код раны.
     * @param bool $internal Внутренняя ли рана.
     *
     * @return array<string, mixed> Параметры.
     */
    private function woundParameters(CharacterRuleSlice $slice, string $code, bool $internal): array
    {
        $spec = $slice->findLive($code)?->getSpec();
        if (!$spec instanceof StateSpec) {
            return [];
        }

        $declared = [];
        foreach ($spec->getParameters() as $parameter) {
            $declared[$parameter->getCode()] = true;
        }

        return array_intersect_key([
            'bandage' => 0,
            'clotting' => 0,
            'internal' => $internal,
            'aided' => false,
            'heldBy' => null,
        ], $declared);
    }

    /**
     * Операции истощения по хукам механик.
     *
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $quotient Частное урона.
     *
     * @return list<array<string, mixed>> Операции.
     *
     * @throws GameInvalidException Если хук битый.
     */
    private function exhaustionOperations(array $hooks, int $quotient): array
    {
        $operations = [];
        foreach ($hooks as $hook) {
            $amount = $this->states->exhaustion($hook['handler'], $hook['payload'], $quotient);
            if ($amount === null || $amount === 0) {
                continue;
            }

            $operations[] = [
                'kind' => 'putState',
                'stateRuleCode' => $this->states->code($hook['payload']),
                'value' => $amount,
            ];
        }

        return $operations;
    }

    /**
     * Проверка Воли при обычном уроне без сознания.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param int $quotient Частное урона.
     * @param string|null $cutting Код раны.
     *
     * @return array{
     *     operations: list<array<string, mixed>>,
     *     consequence: array<string, mixed>,
     *     outcome: string|null
     * }
     *
     * @throws GameInvalidException Если проверка Воли битая.
     */
    private function willEffect(
        CharacterRuleSlice $slice,
        array $sheet,
        int $quotient,
        ?string $cutting,
    ): array {
        $wasUnconscious = $this->states->has($slice, $sheet, 'unconscious')
            || $this->states->has($slice, $sheet, 'death');
        if ($cutting !== null || $quotient === 0 || $wasUnconscious) {
            return ['operations' => [], 'consequence' => [], 'outcome' => null];
        }

        $will = $this->will->will($slice, $sheet, $quotient);
        $operations = $this->decline->operations(
            $sheet,
            $slice,
            $will['operation'],
            $will['declineCodes'],
        );

        return [
            'operations' => $operations,
            'consequence' => ['will' => $will['roll'], 'willOutcome' => $will['outcome']],
            'outcome' => $will['outcome'],
        ];
    }

    /**
     * Нокаут от тупого урона, если Воля не выбила сознание.
     *
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $success РУ.
     * @param DimensionalNumber $injury Повреждение.
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param DimensionalNumber|null $endurance Стойкость.
     * @param bool $knockout Нокаут.
     * @param string|null $willOutcome Исход проверки Воли.
     *
     * @return array{operations: list<array<string, mixed>>, unconscious: bool}
     *
     * @throws GameInvalidException Если состояние без сознания битое.
     */
    private function knockoutEffect(
        array $hooks,
        int $success,
        DimensionalNumber $injury,
        CharacterRuleSlice $slice,
        array $sheet,
        ?DimensionalNumber $endurance,
        bool $knockout,
        ?string $willOutcome,
    ): array {
        if (
            !$knockout || $willOutcome === 'unconscious' || !$this->calc->blunt(
                $hooks,
                $success,
                $injury,
                $slice,
                $sheet,
                $endurance,
            )
        ) {
            return ['operations' => [], 'unconscious' => false];
        }

        $code = $this->decline->topCode($slice);
        if ($code === null) {
            return ['operations' => [], 'unconscious' => false];
        }

        $operations = $this->decline->operations(
            $sheet,
            $slice,
            ['kind' => 'replaceDecline', 'stateRuleCode' => $code],
        );

        return ['operations' => $operations, 'unconscious' => true];
    }

    /**
     * Базовый итог последствий с волей и нокаутом.
     *
     * @param string|null $cutting Код раны.
     * @param int $quotient Частное урона.
     * @param array{kind: string, remainder: array{base: int, size: int}, quotient: int} $split Деление урона.
     * @param DimensionalNumber|null $endurance Стойкость.
     * @param int $wound Сила раны.
     * @param array<string, mixed> $willConsequence Итог Воли.
     * @param bool $unconscious Нокаут.
     * @param array<string, mixed>|null $maim Увечье.
     *
     * @return array<string, mixed> Итог.
     */
    private function consequence(
        ?string $cutting,
        int $quotient,
        array $split,
        ?DimensionalNumber $endurance,
        int $wound,
        array $willConsequence,
        bool $unconscious,
        ?array $maim,
    ): array {
        $consequence = ['wound' => $wound, 'exhaustionDelta' => $cutting ? 0 : $quotient];
        if ($cutting === null) {
            $consequence['damageRemainder'] = $split['remainder'];
        }

        if ($endurance instanceof DimensionalNumber) {
            $consequence['endurance'] = ['base' => $endurance->getBase(), 'size' => $endurance->getSize()];
        }

        $consequence += $willConsequence;
        if ($unconscious) {
            $consequence['unconscious'] = true;
        }

        if ($maim !== null) {
            $consequence['maim'] = $maim;
        }

        return $consequence;
    }

    /**
     * Увечье по истощению и силе раны.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param int $success РУ.
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $delta Изменение истощения.
     * @param int $wound Сила раны.
     * @param bool $immediateDeath Бросать смерть сразу после летального увечья.
     *
     * @return array{operations: list<array<string, mixed>>, maim: array<string, mixed>|null}
     *
     * @throws GameInvalidException Если проверка увечья битая.
     */
    private function maimEffect(
        CharacterRuleSlice $slice,
        array $sheet,
        int $success,
        array $hooks,
        int $delta,
        int $wound,
        bool $immediateDeath,
    ): array {
        if ($this->lethalWounds->isDead($slice, $sheet)) {
            return ['operations' => [], 'maim' => null];
        }

        if ($delta === 0 && $wound <= 0) {
            return ['operations' => [], 'maim' => null];
        }

        $difficulty = max($delta, intdiv($wound, 2)) + $this->calc->getInjuryExtra($hooks, $success);
        $maim = $this->will->maim($slice, $sheet, $difficulty, $hooks);
        $code = $this->states->single($slice, 'maim');
        $outcome = $this->calc->maimOutcome($slice, $sheet, $code, $maim, $difficulty);
        $strength = $outcome['strength'];
        $flags = $outcome['flags'];
        $maim['injury'] = [
            'strength' => $strength,
            'permanent' => $flags['permanent'],
            'temporary' => $strength > 0 && !$flags['permanent'],
            'lethal' => $flags['lethal'],
            'disfiguring' => $flags['disfiguring'],
            'rating' => is_int($maim['rating'] ?? null) ? $maim['rating'] : 0,
            'difficulty' => is_array($maim['difficulty'] ?? null) && is_int($maim['difficulty']['base'] ?? null)
                ? $maim['difficulty']['base']
                : null,
        ];
        $operations = [];
        if ($strength > 0) {
            $operations[] = [
                'kind' => 'putState',
                'stateRuleCode' => $code,
                'value' => $strength,
                'maim' => $outcome['sidecar'],
            ];
            if ($flags['lethal'] && $immediateDeath) {
                $death = $this->lethalWounds->immediate(
                    $slice,
                    $sheet,
                    $this->states->spec($slice, $code),
                    $strength,
                );
                if ($death['roll'] !== null) {
                    $maim['death'] = ['roll' => $death['roll'], 'died' => $death['died']];
                    foreach ($death['operations'] as $operation) {
                        $operations[] = $operation;
                    }
                }
            }
        }

        return ['operations' => $operations, 'maim' => $maim];
    }
}
