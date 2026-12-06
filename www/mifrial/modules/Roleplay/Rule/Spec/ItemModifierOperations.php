<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\Op\SpellEffectOp;

/**
 * Применяет operations модификатора к предмету. Эффекты с подписью не читает.
 */
final class ItemModifierOperations
{
    /**
     * Собирает новый spec. Входной предмет не меняется.
     *
     * @param ItemSpec $item Предмет.
     * @param array<int, ItemModifierSpec> $modifiers Уже посаженные модификаторы.
     * @param array<int, string> $keywordCodes Признаки предмета.
     * @param FormulaContext|null $context Контекст формулы; null — пустой.
     *
     * @return ItemSpec Тот же объект, если правок нет.
     */
    public static function apply(
        ItemSpec $item,
        array $modifiers,
        array $keywordCodes,
        ?FormulaContext $context = null,
    ): ItemSpec {
        $context ??= new FormulaContext();
        $entries = self::entries($modifiers, $keywordCodes, $context);
        $actions = ItemModifierOperationActions::collect($modifiers, $keywordCodes, $context);
        $effects = self::effects($modifiers, $keywordCodes);
        $changed = $entries === [] && $actions === [] && $effects === []
            ? $item
            : ItemModifierOperationItems::write(
                $item,
                ItemModifierOperationNumbers::collapse($entries),
                $actions,
                $effects,
            );

        return ItemModifierOperationSlots::apply($changed, $modifiers, $keywordCodes, $context);
    }

    /**
     * Эффекты инструмента из операций, чьё условие выполнено.
     *
     * @param array<int, ItemModifierSpec> $modifiers Модификаторы.
     * @param array<int, string> $keywordCodes Признаки.
     *
     * @return array<int, SpellCastEffect> Эффекты.
     */
    private static function effects(array $modifiers, array $keywordCodes): array
    {
        $effects = [];
        foreach ($modifiers as $modifier) {
            foreach ($modifier->getOperations() as $operation) {
                if (!ItemModifierOperationWhen::matches($operation->getWhen(), $keywordCodes)) {
                    continue;
                }

                $op = $operation->getOp();
                if ($op instanceof SpellEffectOp) {
                    $effects[] = $op->getEffect();
                }
            }
        }

        return $effects;
    }

    /**
     * Вклады операций, чьё условие выполнено.
     *
     * @param array<int, ItemModifierSpec> $modifiers Модификаторы.
     * @param array<int, string> $keywordCodes Признаки.
     * @param FormulaContext $context Контекст формулы.
     *
     * @return array<int, array<string, int|float|string|null>> Вклады.
     */
    private static function entries(array $modifiers, array $keywordCodes, FormulaContext $context): array
    {
        $entries = [];
        $unique = 0;
        foreach ($modifiers as $modifier) {
            foreach ($modifier->getOperations() as $operation) {
                $entries = self::push($entries, $operation, $keywordCodes, $context, $unique);
            }
        }

        return $entries;
    }

    /**
     * Добавляет вклады одной операции.
     *
     * @param array<int, array<string, int|float|string|null>> $entries Вклады.
     * @param ItemModifierOperation $operation Операция.
     * @param array<int, string> $keywordCodes Признаки.
     * @param FormulaContext $context Контекст формулы.
     * @param int $unique Номер пустого источника.
     *
     * @return array<int, array<string, int|float|string|null>> Вклады.
     */
    private static function push(
        array $entries,
        ItemModifierOperation $operation,
        array $keywordCodes,
        FormulaContext $context,
        int &$unique,
    ): array {
        if (!ItemModifierOperationWhen::matches($operation->getWhen(), $keywordCodes)) {
            return $entries;
        }

        $source = $operation->getSourceCode() ?? "\0" . $unique;
        $unique += 1;
        foreach (ItemModifierOperationWhen::targets($operation) as $target) {
            $entries[] = ItemModifierOperationNumbers::entry($target, $source, $operation->getOp(), $context);
        }

        return $entries;
    }
}
