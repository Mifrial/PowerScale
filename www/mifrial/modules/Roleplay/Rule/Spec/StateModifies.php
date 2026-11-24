<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StateModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModify;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModifyEffect;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Разбор state_modify: общая форма эффекта и гранта.
 */
final class StateModifies
{
    /**
     * Цели.
     */
    private const TARGETS = ['period', 'value', 'damage', 'decay'];

    /**
     * Операции.
     */
    private const OPERATIONS = ['multiply', 'divide', 'add', 'subtract', 'set'];

    /**
     * Эффект состояния.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return StateModifyEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function effect(array $row): StateModifyEffect
    {
        return new StateModifyEffect(self::parse($row, false));
    }

    /**
     * Грант способности.
     *
     * @param array<string, mixed> $row Строка.
     * @param bool $permanent Постоянный.
     *
     * @return StateModifyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function grant(array $row, bool $permanent): StateModifyGrant
    {
        return new StateModifyGrant(self::parse($row, true), $permanent);
    }

    /**
     * Модификатор.
     *
     * @param array<string, mixed> $row Строка.
     * @param bool $legacyAllowed Читать старую форму state_code/amount.
     *
     * @return StateModify Модификатор.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function parse(array $row, bool $legacyAllowed): StateModify
    {
        if (array_key_exists('state_code', $row) || array_key_exists('amount', $row)) {
            if (!$legacyAllowed) {
                throw new RuleSpecShapeException('state_modify');
            }

            foreach (['target_state_code', 'target', 'operation', 'value', 'per_unit'] as $key) {
                if (array_key_exists($key, $row)) {
                    throw new RuleSpecShapeException('state_modify');
                }
            }

            $stateCode = SpecShape::string($row, 'state_code');
            if ($stateCode === '') {
                throw new RuleSpecShapeException('state_code');
            }

            return new StateModify(
                $stateCode,
                'value',
                'add',
                Formulas::scalar($row, 'amount'),
                false,
                SpecShape::optionalString($row, 'source_code'),
                null,
            );
        }

        $stateCode = SpecShape::string($row, 'target_state_code');
        if ($stateCode === '') {
            throw new RuleSpecShapeException('target_state_code');
        }

        $target = SpecShape::string($row, 'target');
        if (!in_array($target, self::TARGETS, true)) {
            throw new RuleSpecShapeException('target');
        }

        $operation = SpecShape::string($row, 'operation');
        if (!in_array($operation, self::OPERATIONS, true)) {
            throw new RuleSpecShapeException('operation');
        }

        $value = array_key_exists('value', $row) ? Formulas::scalar($row, 'value') : null;

        return new StateModify(
            $stateCode,
            $target,
            $operation,
            $value,
            SpecShape::bool($row, 'per_unit'),
            SpecShape::optionalString($row, 'source_code'),
            StateDecayShapes::optional($row),
        );
    }
}
