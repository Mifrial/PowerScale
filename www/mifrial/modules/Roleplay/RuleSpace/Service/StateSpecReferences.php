<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\FixedScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CheckAdvantageEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseSlotEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ParameterCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResistanceEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StatePeriodicity;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRemoveTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Service\StateTickGraph;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\Rule\Spec\StateModifies;

/**
 * Публикационные проверки универсальных состояний: параметры, тики,
 * state_modify, пул серверных проверок и граф.
 *
 * Работает по уже разобранным документам состава; второй парсер не заводится.
 */
final class StateSpecReferences
{
    /**
     * Коды тиковых флагов, которые новая публикация не принимает.
     */
    private const LEGACY_FLAGS = [
        'blood_loss',
        'burning',
        'poisoning',
        'magic_deviation',
        'decline_weakness',
        'decline_disabled',
        'decline_unconscious',
    ];

    /**
     * Проблемы по коду правила.
     *
     * @param array<int, array{code: string, type: string, name: string, spec: array}> $rules Состав.
     *
     * @return array<string, array<int, string>> Сообщения по коду.
     */
    public function messages(array $rules): array
    {
        $types = [];
        $specs = [];
        foreach ($rules as $rule) {
            $types[$rule['code']] = $rule['type'];
            $specs[$rule['code']] = $rule['spec'];
        }

        $messages = [];
        $states = $this->stateSpecs($rules);
        foreach ($states as $code => $spec) {
            $messages[$code] = $this->stateMessages($code, $spec, $types, $specs, $states);
        }

        foreach ($rules as $rule) {
            if ($rule['type'] === 'check') {
                $messages[$rule['code']] = [
                    ...($messages[$rule['code']] ?? []),
                    ...$this->checkMessages($rule['spec'], $specs),
                ];
            }

            if ($rule['type'] === 'ability') {
                $messages[$rule['code']] = [
                    ...($messages[$rule['code']] ?? []),
                    ...$this->abilityMessages($rule['spec'], $types, $specs, $states),
                ];
            }

            if ($rule['type'] === 'poison') {
                $target = $rule['spec']['target_state_code'] ?? null;
                if (is_string($target) && $target !== '' && ($types[$target] ?? null) !== 'state') {
                    $messages[$rule['code']] = [
                        ...($messages[$rule['code']] ?? []),
                        'poison.target_state_code: состояние «' . $target . '» не найдено',
                    ];
                }
            }
        }

        $this->serverPoolMessages($states, $specs, $messages);
        $this->setMessages($states, $rules, $messages);
        $this->cycleMessages($states, $messages);

        return array_filter($messages, static fn (array $items): bool => $items !== []);
    }

    /**
     * Разобранные состояния состава.
     *
     * @param array<int, array{code: string, type: string, name: string, spec: array}> $rules Состав.
     *
     * @return array<string, StateSpec> Состояния по коду.
     */
    private function stateSpecs(array $rules): array
    {
        $states = [];
        foreach ($rules as $rule) {
            if ($rule['type'] !== 'state') {
                continue;
            }

            $read = RuleSpecs::read('state', $rule['spec']);
            $spec = $read->getSpec();
            if ($spec instanceof StateSpec) {
                $states[$rule['code']] = $spec;
            }
        }

        return $states;
    }

    /**
     * Проверки одного состояния.
     *
     * @param string $code Код.
     * @param StateSpec $spec Состояние.
     * @param array<string, string> $types Типы состава.
     * @param array<string, array> $specs Спеки состава.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function stateMessages(
        string $code,
        StateSpec $spec,
        array $types,
        array $specs,
        array $states,
    ): array {
        $messages = [];
        $document = $this->documentOf($code, $specs);
        $catalog = $document['effects_by_code'] ?? null;
        if (is_array($catalog)) {
            foreach ($catalog as $catalogCode => $rows) {
                if (!is_string($catalogCode) || $catalogCode === '') {
                    $messages[] = 'state.effects_by_code: ключ должен быть непустым кодом';
                }

                if (!is_array($rows) || $rows === []) {
                    $messages[] = 'state.effects_by_code: у кода «' . (string) $catalogCode
                        . '» должен быть непустой список эффектов';
                }
            }
        }

        $tickCatalog = $document['ticks_by_code'] ?? null;
        if (is_array($tickCatalog)) {
            foreach ($tickCatalog as $catalogCode => $rows) {
                if (!is_string($catalogCode) || $catalogCode === '') {
                    $messages[] = 'state.ticks_by_code: ключ должен быть непустым кодом';
                }

                if (!is_array($rows) || $rows === []) {
                    $messages[] = 'state.ticks_by_code: у кода «' . (string) $catalogCode
                        . '» должен быть непустой список тиков';
                }
            }
        }

        foreach (self::LEGACY_FLAGS as $flag) {
            if (($document[$flag] ?? false) === true) {
                $messages[] = 'state.' . $flag . ': тиковый флаг удалён, тик задаётся в ticks';
            }
        }

        foreach ($this->effectsOf($code, $specs) as $effect) {
            if (is_array($effect) && ($effect['type'] ?? null) === 'damage_over_time') {
                $messages[] = 'state.effects: damage_over_time переносится в ticks';
            }
        }

        if (
            $spec->getAggregation() !== ''
            && !in_array($spec->getAggregation(), ['sum', 'max', 'independent', 'set'], true)
        ) {
            $messages[] = 'state.aggregation: допустимо sum/max/independent/set';
        }

        if ($spec->getAggregation() === 'set' && $spec->getValueType() !== 'number') {
            $messages[] = 'state.aggregation: set только у number';
        }

        if ($spec->getValueType() !== 'number') {
            if ($spec->getValueMin() !== null || $spec->getValueMax() !== null) {
                $messages[] = 'state.value_min: границы допустимы только для number';
            }
        } elseif (
            $spec->getValueMin() !== null
            && $spec->getValueMax() !== null
            && $spec->getValueMin() > $spec->getValueMax()
        ) {
            $messages[] = 'state.value_min: нижняя граница больше верхней';
        }

        $deathCheckCode = $spec->getDeathCheckCode();
        if ($deathCheckCode !== null) {
            if (!$spec->isMaim()) {
                $messages[] = 'state.death_check_code: допустим только у состояния с maim: true';
            }

            if (($types[$deathCheckCode] ?? null) !== 'check') {
                $messages[] = 'state.death_check_code: проверка «' . $deathCheckCode . '» не найдена';
            }

            $deaths = array_filter($states, static fn (StateSpec $state): bool => $state->isDeath());
            if (count($deaths) !== 1) {
                $messages[] = 'state.death_check_code: в составе должно быть ровно одно состояние с death: true';
            }
        }

        $lethalFailure = $spec->getMaimThresholds()->getLethalFailure();
        if ($lethalFailure !== null && $lethalFailure < 1) {
            $messages[] = 'state.maim_thresholds.lethal_failure: значение должно быть >= 1';
        }

        if ($spec->isDeath()) {
            if (in_array($code, $spec->getSuppressedStateCodes(), true)) {
                $messages[] = 'state.suppressed_state_codes: состояние смерти не может подавлять себя';
            }

            foreach ($states as $otherCode => $other) {
                if ($otherCode !== $code && in_array($code, $other->getSuppressedStateCodes(), true)) {
                    $messages[] = 'state.suppressed_state_codes: состояние смерти не может подавляться';
                    break;
                }
            }
        }

        foreach ($this->parameterMessages($spec, $types) as $message) {
            $messages[] = $message;
        }

        foreach ($spec->getTicks() as $tick) {
            foreach ($this->tickMessages($code, $spec, $tick, $types, $states) as $message) {
                $messages[] = $message;
            }
        }

        foreach ($spec->getTicksByCode() as $catalogCode => $ticks) {
            foreach ($ticks as $tick) {
                foreach ($this->tickMessages($code, $spec, $tick, $types, $states) as $message) {
                    $messages[] = 'state.ticks_by_code[' . $catalogCode . ']: ' . $message;
                }
            }
        }

        foreach ($this->allEffects($spec) as $effect) {
            if ($effect instanceof StateModifyEffect) {
                $modify = $effect->getModify();
                $modifyMessages = $this->modifyMessages(
                    $modify->getTargetStateCode(),
                    $modify->getTarget(),
                    $states,
                    $modify->getOperation(),
                    $modify->getValue(),
                    $modify->getDecay() !== null,
                );
                foreach ($modifyMessages as $message) {
                    $messages[] = $message;
                }
            }

            if ($effect instanceof CheckAdvantageEffect) {
                foreach (
                    $this->advantageMessages(
                        'state.effects.check_advantage',
                        $effect->getCheckCodes(),
                        $effect->getCharacteristicCodes(),
                        $effect->getScale(),
                        $effect->getMaxAbs(),
                        $types,
                    ) as $message
                ) {
                    $messages[] = $message;
                }
            }

            if ($effect instanceof CharacteristicModifyEffect) {
                foreach (
                    $this->modifyScopeMessages(
                        'state.effects.characteristic_modify',
                        $effect->getCharacteristicCode(),
                        $effect->getCheckCodes(),
                        $effect->getCheckKeywords(),
                        $effect->getDamageTypeCodes(),
                        $effect->getDamageTypeGroups(),
                        $types,
                        $specs,
                    ) as $message
                ) {
                    $messages[] = $message;
                }
            }

            if ($effect instanceof ResistanceEffect) {
                if (($types[$effect->getDamageTypeCode()] ?? null) !== 'damage_type') {
                    $messages[] = 'state.effects.resistance: тип урона «'
                        . $effect->getDamageTypeCode() . '» не найден';
                }

                if ($effect->getSourceCode() === '') {
                    $messages[] = 'state.effects.resistance: source_code обязателен';
                }
            }

            if ($effect instanceof DefenseEffect && $effect->getSourceCode() === '') {
                $messages[] = 'state.effects.defense: source_code обязателен';
            }

            if ($effect instanceof DefenseSlotEffect) {
                if (($types[$effect->getTargetItemCode()] ?? null) !== 'item') {
                    $messages[] = 'state.effects.defense_slot: предмет «'
                        . $effect->getTargetItemCode() . '» не найден';
                }

                if ($effect->getSourceCode() === '') {
                    $messages[] = 'state.effects.defense_slot: source_code обязателен';
                }
            }
        }

        return $messages;
    }

    /**
     * Схема параметров.
     *
     * @param StateSpec $spec Состояние.
     * @param array<string, string> $types Типы.
     *
     * @return array<int, string> Сообщения.
     */
    private function parameterMessages(StateSpec $spec, array $types): array
    {
        $messages = [];
        $seen = [];
        $codeParameters = 0;
        $catalog = $spec->getEffectsByCode() !== [] || $spec->getTicksByCode() !== [];
        foreach ($spec->getParameters() as $parameter) {
            $code = $parameter->getCode();
            if (isset($seen[$code])) {
                $messages[] = 'state.parameters: код «' . $code . '» повторяется';
            }

            $seen[$code] = true;
            if ($code === 'value') {
                $messages[] = 'state.parameters: value зарезервировано под значение строки';
            }

            if (($code === 'duration') !== ($parameter->getType() === 'duration')) {
                $messages[] = 'state.parameters: duration — только тип duration и только код duration';
            }

            if ($parameter->getType() === 'code') {
                $codeParameters++;
                $maxChoices = $parameter->getMaxChoices();
                if ($maxChoices === null || $maxChoices < 1) {
                    $messages[] = 'state.parameters: code «' . $code . '» требует max_choices ≥ 1';
                }

                if (!$catalog) {
                    $messages[] = 'state.parameters: code «' . $code . '» без effects_by_code/ticks_by_code';
                }
            } elseif ($parameter->getMaxChoices() !== null) {
                $messages[] = 'state.parameters: max_choices только у code';
            }

            if ($parameter->getType() !== 'int' && ($parameter->getMin() !== null || $parameter->getMax() !== null)) {
                $messages[] = 'state.parameters: min/max только у int';
            }

            if ($parameter->isRequired() && $parameter->hasDefault()) {
                $messages[] = 'state.parameters: required не вместе с default';
            }

            if (
                $parameter->getMin() !== null
                && $parameter->getMax() !== null
                && $parameter->getMin() > $parameter->getMax()
            ) {
                $messages[] = 'state.parameters: min больше max';
            }

            if ($parameter->getType() === 'damage_type') {
                $default = $parameter->getDefault();
                if (!is_string($default) || ($types[$default] ?? null) !== 'damage_type') {
                    $messages[] = 'state.parameters: damage_type «' . $code . '» не найден';
                }
            }

            if ($parameter->getType() === 'periodicity') {
                $default = $parameter->getDefault();
                if (!$default instanceof StatePeriodicity || $default->getStep() !== 'turn') {
                    $messages[] = 'state.parameters: periodicity «' . $code . '» должна иметь step: turn';
                }
            }

            if ($parameter->getType() === 'decay') {
                $default = $parameter->getDefault();
                $kind = $default instanceof StateDecay ? $default->getKind() : null;
                if ($kind !== null && !in_array($kind, ['fixed', 'dimensional'], true)) {
                    $messages[] = 'state.parameters: decay «' . $code . '» допускает только fixed/dimensional';
                }
            }
        }

        if ($codeParameters > 1) {
            $messages[] = 'state.parameters: не более одного code-параметра';
        }

        if ($catalog && $codeParameters === 0) {
            $messages[] = 'state.effects_by_code/ticks_by_code: каталог требует code-параметр';
        }

        return $messages;
    }

    /**
     * Проверки одного тика.
     *
     * @param string $code Код состояния.
     * @param StateSpec $spec Состояние.
     * @param StateTickEffect $tick Тик.
     * @param array<string, string> $types Типы.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function tickMessages(
        string $code,
        StateSpec $spec,
        StateTickEffect $tick,
        array $types,
        array $states,
    ): array {
        if ($tick instanceof StateAddTick) {
            return $this->addTickMessages($code, $tick, $states);
        }

        if ($tick instanceof StateRaiseTick) {
            return $this->raiseTickMessages($code, $spec, $tick, $states);
        }

        if ($tick instanceof StateValueStepTick) {
            return $this->stepTickMessages($spec, $tick);
        }

        if ($tick instanceof ParameterCheckTick) {
            return $this->parameterCheckMessages($spec, $tick, $types);
        }

        if ($tick instanceof StateCheckTick) {
            return $this->checkTickMessages($code, $spec, $tick, $types, $states);
        }

        if ($tick instanceof DamageOverTimeTick) {
            return $this->dotTickMessages($spec, $tick, $types);
        }

        if ($tick instanceof StateRemoveTick) {
            return $this->removeTickMessages($code, $tick, $states);
        }

        return [];
    }

    /**
     * state_remove.
     *
     * @param string $code Источник.
     * @param StateRemoveTick $tick Тик.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function removeTickMessages(string $code, StateRemoveTick $tick, array $states): array
    {
        $targetCode = $tick->getTargetStateCode();
        $target = $states[$targetCode] ?? null;
        $messages = [];
        if ($target === null) {
            $messages[] = 'state.ticks.state_remove: состояние «' . $targetCode . '» не найдено';

            return $messages;
        }

        if ($target->getValueType() !== 'number') {
            $messages[] = 'state.ticks.state_remove: цель «' . $targetCode . '» должна быть number';
        }

        if ($targetCode === $code) {
            $messages[] = 'state.ticks.state_remove: цель не может совпадать с источником';
        }

        return $messages;
    }

    /**
     * state_add.
     *
     * @param string $code Источник.
     * @param StateAddTick $tick Тик.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function addTickMessages(string $code, StateAddTick $tick, array $states): array
    {
        $targetCode = $tick->getTargetStateCode();
        $target = $states[$targetCode] ?? null;
        $messages = [];
        if ($target === null) {
            $messages[] = 'state.ticks.state_add: состояние «' . $targetCode . '» не найдено';
        } else {
            if ($target->getValueType() !== 'number' || $target->getAggregation() !== 'sum') {
                $messages[] = 'state.ticks.state_add: цель «' . $targetCode . '» должна быть number/sum';
            }

            if ($this->hasUnfillableParameter($target)) {
                $messages[] = 'state.ticks.state_add: цель «' . $targetCode
                    . '» имеет required-параметр без default';
            }
        }

        if ($targetCode === $code) {
            $messages[] = 'state.ticks.state_add: цель не может совпадать с источником';
        }

        return $messages;
    }

    /**
     * state_raise.
     *
     * @param string $code Источник.
     * @param StateSpec $spec Состояние.
     * @param StateRaiseTick $tick Тик.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function raiseTickMessages(string $code, StateSpec $spec, StateRaiseTick $tick, array $states): array
    {
        $messages = [];
        if ($tick->getEvery() < 1) {
            $messages[] = 'state.ticks.state_raise: every должен быть больше нуля';
        }

        if ($tick->getOffset() < 0) {
            $messages[] = 'state.ticks.state_raise: offset не может быть отрицательным';
        }

        if ($spec->getValueType() !== 'number' || !in_array($spec->getAggregation(), ['sum', 'max'], true)) {
            $messages[] = 'state.ticks.state_raise: источник должен быть number/sum|max';
        }

        $targetCode = $tick->getTargetStateCode();
        $target = $states[$targetCode] ?? null;
        if ($target === null) {
            $messages[] = 'state.ticks.state_raise: состояние «' . $targetCode . '» не найдено';
        } elseif ($target->getValueType() !== 'number' || !in_array($target->getAggregation(), ['sum', 'max'], true)) {
            $messages[] = 'state.ticks.state_raise: цель «' . $targetCode . '» должна быть number/sum|max';
        } elseif ($this->hasUnfillableParameter($target)) {
            $messages[] = 'state.ticks.state_raise: цель «' . $targetCode
                . '» имеет required-параметр без default';
        }

        if ($targetCode === $code) {
            $messages[] = 'state.ticks.state_raise: цель не может совпадать с источником';
        }

        return $messages;
    }

    /**
     * state_value_step.
     *
     * @param StateSpec $spec Состояние.
     * @param StateValueStepTick $tick Тик.
     *
     * @return array<int, string> Сообщения.
     */
    private function stepTickMessages(StateSpec $spec, StateValueStepTick $tick): array
    {
        if (!in_array($tick->getField(), ['value', 'duration'], true)) {
            return ['state.ticks.state_value_step: field — только value или duration'];
        }

        if ($tick->getField() === 'value' && $spec->getValueType() !== 'number') {
            return ['state.ticks.state_value_step: шаг value только у number'];
        }

        if ($tick->getField() === 'duration' && $this->parameter($spec, 'duration') === null) {
            return ['state.ticks.state_value_step: duration не объявлена параметром'];
        }

        return [];
    }

    /**
     * parameter_check.
     *
     * @param StateSpec $spec Состояние.
     * @param ParameterCheckTick $tick Тик.
     * @param array<string, string> $types Типы.
     *
     * @return array<int, string> Сообщения.
     */
    private function parameterCheckMessages(StateSpec $spec, ParameterCheckTick $tick, array $types): array
    {
        $messages = [];
        if (($types[$tick->getCheckCode()] ?? null) !== 'check') {
            $messages[] = 'state.ticks.parameter_check: проверка «' . $tick->getCheckCode() . '» не найдена';
        }

        $parameter = $this->parameter($spec, $tick->getParameter());
        if ($parameter === null || $parameter->getType() !== 'int') {
            $messages[] = 'state.ticks.parameter_check: параметр «' . $tick->getParameter() . '» должен быть int';
        }

        if ($tick->getOnSuccess() !== 'add_rating') {
            $messages[] = 'state.ticks.parameter_check: on_success — только add_rating';
        }

        if (is_int($tick->getClampMax()) && $tick->getClampMax() < 0) {
            $messages[] = 'state.ticks.parameter_check: clamp_max не может быть отрицательным';
        }

        return $messages;
    }

    /**
     * state_check.
     *
     * @param string $code Источник.
     * @param StateSpec $spec Состояние.
     * @param StateCheckTick $tick Тик.
     * @param array<string, string> $types Типы.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function checkTickMessages(
        string $code,
        StateSpec $spec,
        StateCheckTick $tick,
        array $types,
        array $states,
    ): array {
        $messages = [];
        if (($types[$tick->getCheckCode()] ?? null) !== 'check') {
            $messages[] = 'state.ticks.state_check: проверка «' . $tick->getCheckCode() . '» не найдена';
        }

        if ($spec->getValueType() !== 'number' || !in_array($spec->getAggregation(), ['sum', 'max'], true)) {
            $messages[] = 'state.ticks.state_check: источник должен быть number/sum|max';
        }

        if ($tick->getAtLeast() < 0) {
            $messages[] = 'state.ticks.state_check: at_least не может быть отрицательным';
        }

        if ($tick->getStep() < 1) {
            $messages[] = 'state.ticks.state_check: step должен быть больше нуля';
        }

        if ($tick->getDifficulty()->getBase() < 1) {
            $messages[] = 'state.ticks.state_check: base должен быть больше нуля';
        }

        if (!in_array($tick->getWrite(), ['rating', 'success', 'failure'], true)) {
            $messages[] = 'state.ticks.state_check: write — rating, success или failure';
        }

        if (!in_array($tick->getWhen(), ['increased', 'always'], true)) {
            $messages[] = 'state.ticks.state_check: when — increased или always';
        }

        $targetCode = $tick->getTargetStateCode();
        $target = $states[$targetCode] ?? null;
        if ($target === null) {
            $messages[] = 'state.ticks.state_check: состояние «' . $targetCode . '» не найдено';
        } else {
            if (!in_array($target->getValueType(), ['flag', 'number'], true)) {
                $messages[] = 'state.ticks.state_check: цель «' . $targetCode . '» только flag или number';
            }

            if ($target->getIncreaseCheckCode() !== null) {
                $messages[] = 'state.ticks.state_check: цель «' . $targetCode . '» не может иметь increase_check_code';
            }

            if ($target->isMaim() && $tick->getWrite() !== 'failure') {
                $messages[] = 'state.ticks.state_check: цель maim требует write: failure';
            }

            if ($this->hasUnfillableParameter($target)) {
                $messages[] = 'state.ticks.state_check: цель «' . $targetCode
                    . '» имеет required-параметр без default';
            }
        }

        if ($targetCode === $code) {
            $messages[] = 'state.ticks.state_check: цель не может совпадать с источником';
        }

        return $messages;
    }

    /**
     * damage_over_time.
     *
     * @param StateSpec $spec Состояние.
     * @param DamageOverTimeTick $tick Тик.
     * @param array<string, string> $types Типы.
     *
     * @return array<int, string> Сообщения.
     */
    private function dotTickMessages(StateSpec $spec, DamageOverTimeTick $tick, array $types): array
    {
        $messages = [];
        $kind = $tick->getDamageKind();
        if ($kind === 'value' && !in_array($spec->getValueType(), ['number', 'dimensional'], true)) {
            $messages[] = 'state.ticks.damage_over_time: damage.kind value только у number/dimensional';
        }

        if ($kind === 'parameter') {
            $parameter = $this->parameter($spec, (string) $tick->getParameter());
            if ($parameter === null || !in_array($parameter->getType(), ['int', 'dimensional'], true)) {
                $messages[] = 'state.ticks.damage_over_time: параметр урона должен быть int или dimensional';
            }
        }

        $damageType = $tick->getDamageTypeCode();
        if ($damageType !== null && $this->parameter($spec, 'damage_type_code') !== null) {
            $messages[] = 'state.ticks.damage_over_time: damage_type_code объявлен и параметром, и полем тика';
        }

        if ($damageType === null) {
            $parameter = $this->parameter($spec, 'damage_type_code');
            $default = $parameter?->getDefault();
            $damageType = is_string($default) ? $default : null;
        }

        if ($damageType === null || ($types[$damageType] ?? null) !== 'damage_type') {
            $messages[] = 'state.ticks.damage_over_time: тип урона не разрешён';
        }

        $periodicity = $tick->getPeriodicity();
        if ($periodicity !== null && $this->parameter($spec, 'periodicity') !== null) {
            $messages[] = 'state.ticks.damage_over_time: periodicity объявлена и параметром, и полем тика';
        }

        if ($periodicity !== null && $periodicity->getStep() !== 'turn') {
            $messages[] = 'state.ticks.damage_over_time: periodicity.step — только turn';
        }

        $decay = $tick->getDecay();
        if ($decay !== null && $this->parameter($spec, 'decay') !== null) {
            $messages[] = 'state.ticks.damage_over_time: decay объявлен и параметром, и полем тика';
        }

        if ($decay !== null && !in_array($decay->getKind(), ['fixed', 'dimensional'], true)) {
            $messages[] = 'state.ticks.damage_over_time: decay — только fixed/dimensional';
        }

        return $messages;
    }

    /**
     * У цели есть required-параметр без дефолта.
     *
     * @param StateSpec $state Цель.
     *
     * @return bool Значение.
     */
    private function hasUnfillableParameter(StateSpec $state): bool
    {
        foreach ($state->getParameters() as $parameter) {
            if ($parameter->isRequired() && !$parameter->hasDefault()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Проверки цели state_modify.
     *
     * @param string $targetCode Целевое состояние.
     * @param string $target Цель.
     * @param array<string, StateSpec> $states Состояния.
     * @param string $operation Операция.
     * @param mixed $value Формула или null.
     * @param bool $hasDecay Задано ли новое затухание.
     *
     * @return array<int, string> Сообщения.
     */
    private function modifyMessages(
        string $targetCode,
        string $target,
        array $states,
        string $operation,
        mixed $value,
        bool $hasDecay,
    ): array {
        $state = $states[$targetCode] ?? null;
        if ($state === null) {
            return ['state.effects.state_modify: состояние «' . $targetCode . '» не найдено'];
        }

        $messages = [];
        if ($target === 'value' && $state->getValueType() !== 'number') {
            $messages[] = 'state.effects.state_modify: target value только у number';
        }

        if ($target === 'period' || $target === 'decay') {
            $dots = $this->dotTicks($state);
            if ($dots === []) {
                $messages[] = 'state.effects.state_modify: ' . $target . ' требует damage_over_time у цели';
            } elseif (count($dots) > 1) {
                $messages[] = 'state.effects.state_modify: ' . $target . ' требует одно damage_over_time у цели';
            }
        }

        if ($target === 'damage') {
            foreach ($this->damageOutputMessages($targetCode, $state, $states) as $message) {
                $messages[] = $message;
            }
        }

        if ($target === 'decay' && $operation === 'set') {
            if (!$hasDecay) {
                $messages[] = 'state.effects.state_modify: decay.set требует decay';
            }
        } elseif ($hasDecay) {
            $messages[] = 'state.effects.state_modify: decay только для target decay и operation set';
        }

        if ($value === null && !($target === 'decay' && $operation === 'set')) {
            $messages[] = 'state.effects.state_modify: value обязателен';
        }

        if ($operation === 'divide' && $value instanceof FixedScalar && $value->getValue() === 0) {
            $messages[] = 'state.effects.state_modify: деление на литеральный ноль';
        }

        return $messages;
    }

    /**
     * Damage-выходы цели `state_modify`.
     *
     * @param string $targetCode Целевое состояние.
     * @param StateSpec $state Цель.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function damageOutputMessages(string $targetCode, StateSpec $state, array $states): array
    {
        $dots = $this->dotTicks($state);
        $hasAdd = $this->hasStateAddTarget($states, $targetCode);
        if (count($dots) > 1) {
            return ['state.effects.state_modify: target damage требует одно damage_over_time у цели'];
        }

        if ($dots !== [] && $hasAdd) {
            return ['state.effects.state_modify: target damage не различает damage_over_time и state_add у цели'];
        }

        if ($dots === []) {
            return $hasAdd
                ? []
                : ['state.effects.state_modify: target damage требует damage_over_time или state_add у цели'];
        }

        $dot = $dots[0];
        $messages = [];
        if ($dot->getDamageKind() === 'value') {
            $messages[] = 'state.effects.state_modify: target damage запрещён при damage.kind value';
        }

        if ($dot->getDamageKind() === 'parameter') {
            if ($this->dotParameterIsDimensional($state, $dot)) {
                $messages[] = 'state.effects.state_modify: target damage не меняет dimensional-урон';
            } elseif ($this->parameter($state, (string) $dot->getParameter())?->getType() !== 'int') {
                $messages[] = 'state.effects.state_modify: target damage требует параметр int';
            }
        }

        return $messages;
    }

    /**
     * Есть ли тик `state_add` в цель по всему составу.
     *
     * @param array<string, StateSpec> $states Состояния.
     * @param string $code Цель.
     *
     * @return bool Значение.
     */
    private function hasStateAddTarget(array $states, string $code): bool
    {
        foreach ($states as $state) {
            foreach ($state->getTicks() as $tick) {
                if ($tick instanceof StateAddTick && $tick->getTargetStateCode() === $code) {
                    return true;
                }
            }

            foreach ($state->getTicksByCode() as $ticks) {
                foreach ($ticks as $tick) {
                    if ($tick instanceof StateAddTick && $tick->getTargetStateCode() === $code) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Проверки одного check.
     *
     * @param array $spec Спека.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, string> Сообщения.
     */
    private function checkMessages(array $spec, array $specs): array
    {
        $messages = [];
        $pool = $spec['roll_pool'] ?? null;
        if (is_array($pool) && $this->chainHasCharacteristic($spec, $specs)) {
            $messages[] = 'check.roll_pool: допустим только при пустой цепочке характеристик';
        }

        $outcomes = $spec['outcomes'] ?? null;
        if (!is_array($outcomes)) {
            return $messages;
        }

        $roles = [];
        foreach ($outcomes as $outcome) {
            if (!is_array($outcome)) {
                continue;
            }

            $role = $outcome['role'] ?? null;
            if ($role === null) {
                continue;
            }

            if (!in_array($role, ['weakness', 'disabled', 'unconscious'], true)) {
                $messages[] = 'check.outcomes: роль исхода — weakness, disabled или unconscious';
            }

            $stateCode = $outcome['state_rule_code'] ?? null;
            if (!is_string($stateCode) || $stateCode === '') {
                $messages[] = 'check.outcomes: роль требует state_rule_code';
            }

            if (isset($roles[$role])) {
                $messages[] = 'check.outcomes: роль «' . $role . '» повторяется';
            }

            $roles[$role] = true;
        }

        return $messages;
    }

    /**
     * В цепочке проверки есть характеристика.
     *
     * @param array $spec Спека проверки.
     * @param array<string, array> $specs Спеки.
     *
     * @return bool Значение.
     */
    private function chainHasCharacteristic(array $spec, array $specs): bool
    {
        $seen = [];
        $current = $spec;
        while (is_array($current)) {
            $characteristic = $current['characteristic_code'] ?? null;
            if (is_string($characteristic) && $characteristic !== '') {
                return true;
            }

            $parent = $current['parent_check_code'] ?? null;
            if (!is_string($parent) || isset($seen[$parent])) {
                return false;
            }

            $seen[$parent] = true;
            $current = $specs[$parent] ?? null;
        }

        return false;
    }

    /**
     * Проверки способности: гранты state_modify, characteristic_modify и check_advantage.
     *
     * @param array $spec Спека способности.
     * @param array<string, string> $types Типы.
     * @param array<string, array> $specs Спеки.
     * @param array<string, StateSpec> $states Состояния.
     *
     * @return array<int, string> Сообщения.
     */
    private function abilityMessages(array $spec, array $types, array $specs, array $states): array
    {
        $messages = [];
        if (($spec['type'] ?? null) === 'process' && is_array($spec['process'] ?? null)) {
            foreach ($this->stringList($spec['process']['close_state_codes'] ?? []) as $stateCode) {
                if (($types[$stateCode] ?? null) !== 'state') {
                    $messages[] = 'process.close_state_codes: состояние «' . $stateCode . '» не найдено';
                }
            }
        }

        foreach ($this->grantsOf($spec) as $grant) {
            $type = $grant['type'] ?? null;
            if ($type === 'lineage_access' || $type === 'lineage_modify') {
                foreach (
                    $this->lineageGrantMessages(
                        'grant.' . $type,
                        $grant['codes'] ?? null,
                        $type === 'lineage_access',
                    ) as $message
                ) {
                    $messages[] = $message;
                }

                continue;
            }

            if ($type === 'purchase_discount') {
                foreach (
                    $this->purchaseDiscountMessages(
                        'grant.purchase_discount',
                        $grant['group_codes'] ?? null,
                        $types,
                        $specs,
                    ) as $message
                ) {
                    $messages[] = $message;
                }

                continue;
            }

            if ($type === 'check_advantage') {
                foreach (
                    $this->advantageMessages(
                        'grant.check_advantage',
                        $this->stringList($grant['check_codes'] ?? []),
                        [],
                        null,
                        null,
                        $types,
                    ) as $message
                ) {
                    $messages[] = $message;
                }

                continue;
            }

            if ($type === 'characteristic_modify') {
                $characteristic = $grant['characteristic_code'] ?? null;
                foreach (
                    $this->modifyScopeMessages(
                        'grant.characteristic_modify',
                        is_string($characteristic) ? $characteristic : '',
                        $this->stringList($grant['check_codes'] ?? []),
                        [],
                        $this->stringList($grant['damage_type_codes'] ?? []),
                        $this->stringList($grant['damage_type_groups'] ?? []),
                        $types,
                        $specs,
                    ) as $message
                ) {
                    $messages[] = $message;
                }

                continue;
            }

            if ($type !== 'state_modify') {
                continue;
            }

            if (array_key_exists('state_code', $grant) || array_key_exists('amount', $grant)) {
                $messages[] = 'grant.state_modify: старая форма state_code/amount запрещена';

                continue;
            }

            try {
                $modify = StateModifies::grant($grant, true)->getModify();
            } catch (RuleSpecShapeException) {
                continue;
            }

            if (($types[$modify->getTargetStateCode()] ?? null) !== 'state') {
                $messages[] = 'grant.state_modify: состояние «' . $modify->getTargetStateCode() . '» не найдено';

                continue;
            }

            foreach (
                $this->modifyMessages(
                    $modify->getTargetStateCode(),
                    $modify->getTarget(),
                    $states,
                    $modify->getOperation(),
                    $modify->getValue(),
                    $modify->getDecay() !== null,
                ) as $message
            ) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * Ссылки scoped characteristic_modify: характеристика, проверки, признаки, типы урона.
     *
     * @param string $prefix Префикс сообщения.
     * @param string $characteristicCode Характеристика.
     * @param array $checkCodes Коды проверок.
     * @param array $checkKeywords Признаки проверок.
     * @param array $damageTypeCodes Коды типов урона.
     * @param array $damageTypeGroups Группы типов урона.
     * @param array<string, string> $types Типы.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, string> Сообщения.
     */
    private function modifyScopeMessages(
        string $prefix,
        string $characteristicCode,
        array $checkCodes,
        array $checkKeywords,
        array $damageTypeCodes,
        array $damageTypeGroups,
        array $types,
        array $specs,
    ): array {
        $messages = [];
        if ($checkCodes !== [] && ($damageTypeCodes !== [] || $damageTypeGroups !== [])) {
            $messages[] = $prefix . ': check_codes и damage-скоуп несовместимы';
        }

        if ($checkKeywords !== [] && ($damageTypeCodes !== [] || $damageTypeGroups !== [])) {
            $messages[] = $prefix . ': check_keywords и damage-скоуп несовместимы';
        }

        $messages = [
            ...$messages,
            ...$this->advantageMessages(
                $prefix,
                $checkCodes,
                $characteristicCode === '' ? [] : [$characteristicCode],
                null,
                null,
                $types,
            ),
        ];
        foreach ($this->damageScopeMessages($prefix, $damageTypeCodes, $damageTypeGroups, $types, $specs) as $message) {
            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * Ссылки damage-scope: типы урона и объявленные группы.
     *
     * @param string $prefix Префикс сообщения.
     * @param array $damageTypeCodes Коды типов урона.
     * @param array $damageTypeGroups Группы типов урона.
     * @param array<string, string> $types Типы.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, string> Сообщения.
     */
    private function damageScopeMessages(
        string $prefix,
        array $damageTypeCodes,
        array $damageTypeGroups,
        array $types,
        array $specs,
    ): array {
        $messages = [];
        foreach ($this->stringList($damageTypeCodes) as $code) {
            if (($types[$code] ?? null) !== 'damage_type') {
                $messages[] = $prefix . ': тип урона «' . $code . '» не найден';
            }
        }

        $known = [];
        foreach ($types as $code => $type) {
            if ($type !== 'damage_type') {
                continue;
            }

            foreach ($this->stringList($specs[$code]['groups'] ?? []) as $group) {
                $known[$group] = true;
            }
        }

        foreach ($this->stringList($damageTypeGroups) as $group) {
            if (!isset($known[$group])) {
                $messages[] = $prefix . ': группа урона «' . $group . '» не объявлена';
            }
        }

        return $messages;
    }

    /**
     * Ссылки и форма check_advantage.
     *
     * @param string $prefix Префикс сообщения.
     * @param array $checkCodes Коды проверок.
     * @param array $characteristicCodes Коды характеристик.
     * @param string|null $scale Масштаб.
     * @param int|null $maxAbs Потолок модуля.
     * @param array<string, string> $types Типы.
     *
     * @return array<int, string> Сообщения.
     */
    private function advantageMessages(
        string $prefix,
        array $checkCodes,
        array $characteristicCodes,
        ?string $scale,
        ?int $maxAbs,
        array $types,
    ): array {
        $messages = [];
        if ($scale !== null && $scale !== 'sign') {
            $messages[] = $prefix . ': scale — только sign';
        }

        if ($maxAbs !== null && $maxAbs < 0) {
            $messages[] = $prefix . ': max_abs не может быть отрицательным';
        }

        foreach ($this->stringList($checkCodes) as $code) {
            if (($types[$code] ?? null) !== 'check') {
                $messages[] = $prefix . ': проверка «' . $code . '» не найдена';
            }
        }

        foreach ($this->stringList($characteristicCodes) as $code) {
            if (($types[$code] ?? null) !== 'characteristic') {
                $messages[] = $prefix . ': характеристика «' . $code . '» не найдена';
            }
        }

        return $messages;
    }

    /**
     * Мягкая проверка кодов грантов родословной: непустые, без повторов.
     *
     * @param string $prefix Префикс сообщения.
     * @param mixed $codes Сырой список.
     * @param bool $required Список обязателен.
     *
     * @return array<int, string> Сообщения.
     */
    private function lineageGrantMessages(string $prefix, mixed $codes, bool $required): array
    {
        if ($codes === null) {
            return $required ? [$prefix . ': codes обязателен'] : [];
        }

        if (!is_array($codes) || !array_is_list($codes)) {
            return [$prefix . ': codes — список кодов'];
        }

        $messages = [];
        $seen = [];
        foreach ($codes as $code) {
            if (!is_string($code) || $code === '') {
                $messages[] = $prefix . ': код должен быть непустой строкой';

                continue;
            }

            if (isset($seen[$code])) {
                $messages[] = $prefix . ': код «' . $code . '» повторяется';
            }

            $seen[$code] = true;
        }

        return $messages;
    }

    /**
     * Ссылки purchase_discount: группы существуют и являются группами карточек.
     *
     * @param string $prefix Префикс сообщения.
     * @param mixed $codes Сырой список.
     * @param array<string, string> $types Типы.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, string> Сообщения.
     */
    private function purchaseDiscountMessages(string $prefix, mixed $codes, array $types, array $specs): array
    {
        if ($codes === null) {
            return [$prefix . ': group_codes обязателен'];
        }

        if (!is_array($codes) || !array_is_list($codes)) {
            return [$prefix . ': group_codes — список кодов'];
        }

        if ($codes === []) {
            return [$prefix . ': group_codes не может быть пустым'];
        }

        $messages = [];
        $seen = [];
        foreach ($codes as $code) {
            if (!is_string($code) || $code === '') {
                $messages[] = $prefix . ': код должен быть непустой строкой';

                continue;
            }

            if (isset($seen[$code])) {
                $messages[] = $prefix . ': код «' . $code . '» повторяется';
            }

            $seen[$code] = true;
            if (!isset($types[$code])) {
                $messages[] = $prefix . ': группа «' . $code . '» не найдена';

                continue;
            }

            if ($types[$code] !== 'ability' || ($specs[$code]['type'] ?? null) !== 'group') {
                $messages[] = $prefix . ': группа «' . $code . '» не является группой';
            }
        }

        return $messages;
    }

    /**
     * Строковые коды из сырого списка.
     *
     * @param mixed $value Значение.
     *
     * @return array<int, string> Коды.
     */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $codes = [];
        foreach ($value as $code) {
            if (is_string($code) && $code !== '') {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Гранты способности без блоков уровня.
     *
     * @param array $spec Спека.
     *
     * @return array<int, array<string, mixed>> Гранты.
     */
    private function grantsOf(array $spec): array
    {
        $rows = $spec['grants'] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $grants = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            if (isset($row['grants']) && is_array($row['grants'])) {
                foreach ($row['grants'] as $nested) {
                    if (is_array($nested)) {
                        $grants[] = $nested;
                    }
                }

                continue;
            }

            $grants[] = $row;
        }

        return $grants;
    }

    /**
     * Серверная проверка обязана разрешать пул сама.
     *
     * @param array<string, StateSpec> $states Состояния.
     * @param array<string, array> $specs Спеки.
     * @param array<string, array<int, string>> $messages Сообщения.
     *
     * @return void
     */
    private function serverPoolMessages(array $states, array $specs, array &$messages): void
    {
        foreach ($states as $code => $state) {
            $checks = [];
            if ($state->getIncreaseCheckCode() !== null) {
                $checks[] = $state->getIncreaseCheckCode();
            }

            if ($state->getCheckCode() !== null) {
                $checks[] = $state->getCheckCode();
            }

            if ($state->getDeathCheckCode() !== null) {
                $checks[] = $state->getDeathCheckCode();
            }

            foreach ($state->getTicks() as $tick) {
                if ($tick instanceof ParameterCheckTick || $tick instanceof StateCheckTick) {
                    $checks[] = $tick->getCheckCode();
                }
            }

            foreach ($state->getTicksByCode() as $ticks) {
                foreach ($ticks as $tick) {
                    if ($tick instanceof ParameterCheckTick || $tick instanceof StateCheckTick) {
                        $checks[] = $tick->getCheckCode();
                    }
                }
            }

            foreach (array_unique($checks) as $checkCode) {
                if (!isset($specs[$checkCode])) {
                    continue;
                }

                if (!$this->poolResolvable($checkCode, $specs)) {
                    $messages[$code][] = 'state.check_code: серверная проверка «' . $checkCode
                        . '» должна задавать характеристику или roll_pool';
                }
            }
        }
    }

    /**
     * Пул разрешим из карточки или её предков.
     *
     * @param string $checkCode Проверка.
     * @param array<string, array> $specs Спеки.
     *
     * @return bool Значение.
     */
    private function poolResolvable(string $checkCode, array $specs): bool
    {
        $seen = [];
        $current = $checkCode;
        while ($current !== '' && !isset($seen[$current])) {
            $seen[$current] = true;
            $check = $specs[$current] ?? null;
            if (!is_array($check)) {
                return false;
            }

            $characteristic = $check['characteristic_code'] ?? null;
            if (is_string($characteristic) && $characteristic !== '') {
                return true;
            }

            if (is_array($check['roll_pool'] ?? null)) {
                return true;
            }

            $parent = $check['parent_check_code'] ?? null;
            $current = is_string($parent) ? $parent : '';
        }

        return false;
    }

    /**
     * Не больше одного set на пару «цель + поле» во всей ревизии.
     *
     * @param array<string, StateSpec> $states Состояния.
     * @param array<int, array{code: string, type: string, name: string, spec: array}> $rules Состав.
     * @param array<string, array<int, string>> $messages Сообщения.
     *
     * @return void
     */
    private function setMessages(array $states, array $rules, array &$messages): void
    {
        $seen = [];
        foreach ($states as $code => $state) {
            foreach ($this->allEffects($state) as $effect) {
                if (!$effect instanceof StateModifyEffect) {
                    continue;
                }

                $modify = $effect->getModify();
                if ($modify->getOperation() !== 'set') {
                    continue;
                }

                $this->rememberSet($seen, $code, $modify->getTargetStateCode(), $modify->getTarget(), $messages);
            }
        }

        foreach ($rules as $rule) {
            if ($rule['type'] !== 'ability') {
                continue;
            }

            foreach ($this->grantsOf($rule['spec']) as $grant) {
                if (($grant['type'] ?? null) !== 'state_modify' || ($grant['operation'] ?? null) !== 'set') {
                    continue;
                }

                $target = $grant['target_state_code'] ?? null;
                $field = $grant['target'] ?? null;
                if (is_string($target) && is_string($field)) {
                    $this->rememberSet($seen, $rule['code'], $target, $field, $messages);
                }
            }
        }
    }

    /**
     * Учитывает set и пишет проблему на повтор.
     *
     * @param array<string, string> $seen Уже встреченные пары.
     * @param string $code Правило.
     * @param string $target Цель.
     * @param string $field Поле.
     * @param array<string, array<int, string>> $messages Сообщения.
     *
     * @return void
     */
    private function rememberSet(array &$seen, string $code, string $target, string $field, array &$messages): void
    {
        $key = $target . '|' . $field;
        if (isset($seen[$key])) {
            $messages[$code][] = 'state_modify: set для ' . $target . '.' . $field
                . ' уже задан в «' . $seen[$key] . '»';

            return;
        }

        $seen[$key] = $code;
    }

    /**
     * Цикл графа тиков.
     *
     * @param array<string, StateSpec> $states Состояния.
     * @param array<string, array<int, string>> $messages Сообщения.
     *
     * @return void
     */
    private function cycleMessages(array $states, array &$messages): void
    {
        try {
            (new StateTickGraph())->order($states);
        } catch (RuleInvalidException $exception) {
            foreach ($states as $code => $state) {
                if ($state->getTicks() !== [] || $state->getTicksByCode() !== []) {
                    $messages[$code][] = 'state.ticks: ' . $exception->getMessage();
                }
            }
        }
    }

    /**
     * Все эффекты состояния: базовые и каталог по кодам.
     *
     * @param StateSpec $spec Состояние.
     *
     * @return array<int, StateEffect> Эффекты.
     */
    private function allEffects(StateSpec $spec): array
    {
        $effects = $spec->getEffects();
        foreach ($spec->getEffectsByCode() as $rows) {
            foreach ($rows as $effect) {
                $effects[] = $effect;
            }
        }

        return $effects;
    }

    /**
     * Параметр состояния по коду.
     *
     * @param StateSpec $spec Состояние.
     * @param string $code Код.
     *
     * @return StateParameter|null Параметр или null.
     */
    private function parameter(StateSpec $spec, string $code): ?StateParameter
    {
        foreach ($spec->getParameters() as $parameter) {
            if ($parameter->getCode() === $code) {
                return $parameter;
            }
        }

        return null;
    }

    /**
     * DOT-тики состояния.
     *
     * @param StateSpec $spec Состояние.
     *
     * @return array<int, DamageOverTimeTick> Тики.
     */
    private function dotTicks(StateSpec $spec): array
    {
        $ticks = [];
        foreach ($spec->getTicks() as $tick) {
            if ($tick instanceof DamageOverTimeTick) {
                $ticks[] = $tick;
            }
        }

        return $ticks;
    }

    /**
     * Параметр урона DOT — dimensional.
     *
     * @param StateSpec $spec Состояние.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return bool Значение.
     */
    private function dotParameterIsDimensional(StateSpec $spec, DamageOverTimeTick $tick): bool
    {
        $parameter = $this->parameter($spec, (string) $tick->getParameter());

        return $parameter !== null && $parameter->getType() === 'dimensional';
    }

    /**
     * Документ состояния из состава.
     *
     * @param string $code Код.
     * @param array<string, array> $specs Спеки.
     *
     * @return array Спека.
     */
    private function documentOf(string $code, array $specs): array
    {
        return $specs[$code] ?? [];
    }

    /**
     * Эффекты состояния из состава: базовые и каталог по кодам.
     *
     * @param string $code Код.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, mixed> Эффекты.
     */
    private function effectsOf(string $code, array $specs): array
    {
        $document = $this->documentOf($code, $specs);
        $effects = $document['effects'] ?? null;
        $list = is_array($effects) ? array_values($effects) : [];
        $catalog = $document['effects_by_code'] ?? null;
        if (is_array($catalog)) {
            foreach ($catalog as $rows) {
                if (!is_array($rows)) {
                    continue;
                }

                foreach ($rows as $row) {
                    $list[] = $row;
                }
            }
        }

        return $list;
    }
}
