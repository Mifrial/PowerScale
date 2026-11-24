<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\FixedScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ParameterCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StatePeriodicity;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Service\StateTickGraph;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;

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
                    ...$this->abilityMessages($rule['spec'], $types),
                ];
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

        foreach ($this->parameterMessages($spec, $types) as $message) {
            $messages[] = $message;
        }

        foreach ($spec->getTicks() as $tick) {
            foreach ($this->tickMessages($code, $spec, $tick, $types, $states) as $message) {
                $messages[] = $message;
            }
        }

        foreach ($spec->getEffects() as $effect) {
            if (!$effect instanceof StateModifyEffect) {
                continue;
            }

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

        return [];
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

        if ($target !== 'value') {
            $dot = $this->dotOf($state);
            if ($dot === null) {
                $messages[] = 'state.effects.state_modify: ' . $target . ' требует damage_over_time у цели';
            } elseif ($target === 'damage' && $dot->getDamageKind() === 'value') {
                $messages[] = 'state.effects.state_modify: target damage запрещён при damage.kind value';
            } elseif (
                $target === 'damage'
                && $dot->getDamageKind() === 'parameter'
                && $this->dotParameterIsDimensional($state, $dot)
            ) {
                $messages[] = 'state.effects.state_modify: target damage не меняет dimensional-урон';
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
     * Проверки способности: гранты state_modify в новой форме.
     *
     * @param array $spec Спека способности.
     * @param array<string, string> $types Типы.
     *
     * @return array<int, string> Сообщения.
     */
    private function abilityMessages(array $spec, array $types): array
    {
        $messages = [];
        foreach ($this->grantsOf($spec) as $grant) {
            if (($grant['type'] ?? null) !== 'state_modify') {
                continue;
            }

            if (array_key_exists('state_code', $grant) || array_key_exists('amount', $grant)) {
                $messages[] = 'grant.state_modify: старая форма state_code/amount запрещена';
            }

            $target = $grant['target_state_code'] ?? null;
            if (!is_string($target) || ($types[$target] ?? null) !== 'state') {
                $messages[] = 'grant.state_modify: состояние «' . (is_string($target) ? $target : '') . '» не найдено';
            }
        }

        return $messages;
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

            foreach ($state->getTicks() as $tick) {
                if ($tick instanceof ParameterCheckTick || $tick instanceof StateCheckTick) {
                    $checks[] = $tick->getCheckCode();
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
            foreach ($state->getEffects() as $effect) {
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
                if ($state->getTicks() !== []) {
                    $messages[$code][] = 'state.ticks: ' . $exception->getMessage();
                }
            }
        }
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
     * Единственный DOT-тик состояния.
     *
     * @param StateSpec $spec Состояние.
     *
     * @return DamageOverTimeTick|null Тик или null.
     */
    private function dotOf(StateSpec $spec): ?DamageOverTimeTick
    {
        $found = null;
        foreach ($spec->getTicks() as $tick) {
            if (!$tick instanceof DamageOverTimeTick) {
                continue;
            }

            if ($found !== null) {
                return null;
            }

            $found = $tick;
        }

        return $found;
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
     * Эффекты состояния из состава.
     *
     * @param string $code Код.
     * @param array<string, array> $specs Спеки.
     *
     * @return array<int, mixed> Эффекты.
     */
    private function effectsOf(string $code, array $specs): array
    {
        $effects = $this->documentOf($code, $specs)['effects'] ?? null;

        return is_array($effects) ? $effects : [];
    }
}
