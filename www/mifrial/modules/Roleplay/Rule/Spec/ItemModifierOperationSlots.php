<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ArmorBlock;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\BlockProfile;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\DefenseSlot;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\Op\ArmorReliabilityOp;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\Op\DefenseSlotOp;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\Op\ManaCapacityOp;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\Op\ResistanceOp;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ResistanceSlot;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Слои защиты и сопротивлений: defense_slot, resistance и надёжность брони.
 */
final class ItemModifierOperationSlots
{
    /**
     * Признак блока оружия.
     */
    private const WEAPON = 'weapon';

    /**
     * Признак блока щита.
     */
    private const SHIELD = 'shield';

    /**
     * Признак блока брони.
     */
    private const ARMOR = 'armor';

    /**
     * Дописывает слоты в копию предмета. Числовые операции уже применены.
     *
     * @param ItemSpec $item Предмет.
     * @param array<int, ItemModifierSpec> $modifiers Модификаторы.
     * @param array<int, string> $keywordCodes Признаки предмета.
     * @param FormulaContext $context Контекст формулы.
     *
     * @return ItemSpec Копия или тот же объект.
     */
    public static function apply(
        ItemSpec $item,
        array $modifiers,
        array $keywordCodes,
        FormulaContext $context,
    ): ItemSpec {
        $armor = $item->getArmor();
        $block = $item->getBlockProfile();
        $capacity = $item->getManaCapacity();
        $removals = [];
        $changed = false;

        foreach ($modifiers as $modifier) {
            foreach ($modifier->getOperations() as $operation) {
                if (!ItemModifierOperationWhen::matches($operation->getWhen(), $keywordCodes)) {
                    continue;
                }

                [$toArmor, $toBlock] = self::scopes($operation);
                $op = $operation->getOp();
                if ($op instanceof ManaCapacityOp) {
                    $next = self::manaCapacity($capacity, $op);
                    if ($next !== $capacity) {
                        $capacity = $next;
                        $changed = true;
                    }

                    continue;
                }

                if ($op instanceof DefenseSlotOp) {
                    if (!$toArmor) {
                        continue;
                    }

                    $armor ??= new ArmorBlock(null, null, [], [], []);
                    $armor = self::withDefenseSlot($armor, $op, $operation->getSourceCode(), $context);
                    $changed = true;
                    continue;
                }

                if ($op instanceof ArmorReliabilityOp) {
                    if (!$toArmor || $armor === null) {
                        continue;
                    }

                    $armor = self::withReliability($armor, $op);
                    $changed = true;
                    continue;
                }

                if (!$op instanceof ResistanceOp) {
                    continue;
                }

                if ($op->getMode() === 'remove') {
                    $removals[] = $operation;
                    continue;
                }

                if ($toArmor && $armor !== null) {
                    $armor = new ArmorBlock(
                        $armor->getStrengthPenalty(),
                        $armor->getMaxAgility(),
                        $armor->getCharacteristicLimits(),
                        $armor->getDefenseSlots(),
                        self::withResistance($armor->getResistanceSlots(), $op, $operation->getSourceCode()),
                    );
                    $changed = true;
                }

                if ($toBlock && $block !== null) {
                    $block = new BlockProfile(
                        $block->getEfficiency(),
                        $block->getDefense(),
                        self::withResistance($block->getResistances(), $op, $operation->getSourceCode()),
                    );
                    $changed = true;
                }
            }
        }

        foreach ($removals as $operation) {
            $op = $operation->getOp();
            if (!$op instanceof ResistanceOp) {
                continue;
            }

            [$toArmor, $toBlock] = self::scopes($operation);
            if ($toArmor && $armor !== null) {
                $armor = new ArmorBlock(
                    $armor->getStrengthPenalty(),
                    $armor->getMaxAgility(),
                    $armor->getCharacteristicLimits(),
                    $armor->getDefenseSlots(),
                    self::withoutResistance($armor->getResistanceSlots(), $op, $operation->getSourceCode()),
                );
                $changed = true;
            }

            if ($toBlock && $block !== null) {
                $block = new BlockProfile(
                    $block->getEfficiency(),
                    $block->getDefense(),
                    self::withoutResistance($block->getResistances(), $op, $operation->getSourceCode()),
                );
                $changed = true;
            }
        }

        if (!$changed) {
            return $item;
        }

        return ItemModifierOperationItems::slots($item, $armor, $block, $capacity);
    }

    /**
     * Новое значение ёмкости маны.
     *
     * @param int $capacity Текущее.
     * @param ManaCapacityOp $op Операция.
     *
     * @return int Ёмкость.
     */
    private static function manaCapacity(int $capacity, ManaCapacityOp $op): int
    {
        if ($op->getSet() !== null) {
            return max(0, $op->getSet());
        }

        if ($op->getAdd() === null) {
            return $capacity;
        }

        return max(0, $capacity + $op->getAdd());
    }

    /**
     * Блоки, которые выбирает операция.
     *
     * @param ItemModifierOperation $operation Операция.
     *
     * @return array{0: bool, 1: bool} Броня и блок.
     */
    private static function scopes(ItemModifierOperation $operation): array
    {
        $parts = ItemModifierOperationWhen::parts($operation->getWhen());

        return [
            in_array(self::ARMOR, $parts, true),
            in_array(self::WEAPON, $parts, true) || in_array(self::SHIELD, $parts, true),
        ];
    }

    /**
     * Броня с новым слоем защиты.
     *
     * @param ArmorBlock $armor Броня.
     * @param DefenseSlotOp $op Операция.
     * @param string|null $sourceCode Источник.
     * @param FormulaContext $context Контекст.
     *
     * @return ArmorBlock Броня.
     */
    private static function withDefenseSlot(
        ArmorBlock $armor,
        DefenseSlotOp $op,
        ?string $sourceCode,
        FormulaContext $context,
    ): ArmorBlock {
        $value = (new FormulaEvaluations())->evaluateDimensional($op->getValue(), $context);
        $slots = $armor->getDefenseSlots();
        $slots[] = new DefenseSlot($value, $op->getDurability(), $sourceCode, $op->isProtectsInternal());

        return new ArmorBlock(
            $armor->getStrengthPenalty(),
            $armor->getMaxAgility(),
            $armor->getCharacteristicLimits(),
            $slots,
            $armor->getResistanceSlots(),
        );
    }

    /**
     * Надёжность defense- и resistance-слотов брони.
     *
     * @param ArmorBlock $armor Броня.
     * @param ArmorReliabilityOp $op Операция.
     *
     * @return ArmorBlock Броня.
     */
    private static function withReliability(ArmorBlock $armor, ArmorReliabilityOp $op): ArmorBlock
    {
        $defense = [];
        foreach ($armor->getDefenseSlots() as $slot) {
            $defense[] = new DefenseSlot(
                $slot->getDefense(),
                self::reliability($slot->getDurability(), $op),
                $slot->getSourceCode(),
                $slot->isProtectsInternal(),
            );
        }

        $resistance = [];
        foreach ($armor->getResistanceSlots() as $slot) {
            $resistance[] = new ResistanceSlot(
                $slot->getDamageTypeCode(),
                $slot->getValue(),
                self::reliability($slot->getDurability(), $op),
                $slot->getSourceCode(),
                $slot->isProtectsInternal(),
            );
        }

        return new ArmorBlock(
            $armor->getStrengthPenalty(),
            $armor->getMaxAgility(),
            $armor->getCharacteristicLimits(),
            $defense,
            $resistance,
        );
    }

    /**
     * Новое значение надёжности слота.
     *
     * @param int|null $durability Текущее.
     * @param ArmorReliabilityOp $op Операция.
     *
     * @return int|null Значение или null.
     */
    private static function reliability(?int $durability, ArmorReliabilityOp $op): ?int
    {
        if ($op->getSet() !== null) {
            return $op->getSet();
        }

        if ($op->getAdd() === null) {
            return $durability;
        }

        return ($durability ?? 0) + $op->getAdd();
    }

    /**
     * Слоты после операции resistance.
     *
     * @param array<int, ResistanceSlot> $slots Слоты.
     * @param ResistanceOp $op Операция.
     * @param string|null $sourceCode Источник операции.
     *
     * @return array<int, ResistanceSlot> Слоты.
     */
    private static function withResistance(array $slots, ResistanceOp $op, ?string $sourceCode): array
    {
        $index = self::find($slots, $op->getDamageTypeCode());
        if ($index === null) {
            $slots[] = new ResistanceSlot(
                $op->getDamageTypeCode(),
                self::changed(new DimensionalNumber(0, 0), $op),
                $op->getDurability(),
                $sourceCode,
            );

            return $slots;
        }

        $slot = $slots[$index];
        $slots[$index] = new ResistanceSlot(
            $slot->getDamageTypeCode(),
            self::changed($slot->getValue(), $op),
            $slot->getDurability(),
            $slot->getSourceCode(),
            $slot->isProtectsInternal(),
        );

        return $slots;
    }

    /**
     * Изменённое значение слота.
     *
     * @param DimensionalNumber $value Текущее.
     * @param ResistanceOp $op Операция.
     *
     * @return DimensionalNumber Значение.
     */
    private static function changed(DimensionalNumber $value, ResistanceOp $op): DimensionalNumber
    {
        if ($op->getMode() === 'add') {
            return new DimensionalNumber($value->getBase() + $op->getValue(), $value->getSize() + ($op->getSize() ?? 0));
        }

        if ($op->getMode() === 'add_size') {
            return new DimensionalNumber($value->getBase(), $value->getSize() + $op->getValue());
        }

        $floor = new DimensionalNumber($op->getValue(), $op->getSize() ?? 0);

        return $value->compare($floor) < 0 ? $floor : $value;
    }

    /**
     * Слоты без совпавших сопротивлений.
     *
     * @param array<int, ResistanceSlot> $slots Слоты.
     * @param ResistanceOp $op Операция.
     * @param string|null $sourceCode Источник операции.
     *
     * @return array<int, ResistanceSlot> Слоты.
     */
    private static function withoutResistance(array $slots, ResistanceOp $op, ?string $sourceCode): array
    {
        $kept = [];
        foreach ($slots as $slot) {
            $sameType = $slot->getDamageTypeCode() === $op->getDamageTypeCode();
            $sameSource = $sourceCode === null || $slot->getSourceCode() === $sourceCode;
            if ($sameType && $sameSource) {
                continue;
            }

            $kept[] = $slot;
        }

        return $kept;
    }

    /**
     * Индекс слота по типу урона.
     *
     * @param array<int, ResistanceSlot> $slots Слоты.
     * @param string $damageTypeCode Тип урона.
     *
     * @return int|null Индекс или null.
     */
    private static function find(array $slots, string $damageTypeCode): ?int
    {
        foreach ($slots as $index => $slot) {
            if ($slot->getDamageTypeCode() === $damageTypeCode) {
                return $index;
            }
        }

        return null;
    }
}
