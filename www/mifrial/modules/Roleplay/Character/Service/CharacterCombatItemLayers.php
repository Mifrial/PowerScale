<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Roleplay\Character\Dto\CharacterCombatLayer;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterEffectiveItems;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Слои надетых предметов: броня каждой строки и профиль выбранного блока.
 */
final class CharacterCombatItemLayers
{
    private const BLOCK_SOURCE = 'От блокирования';

    private readonly CharacterEffectiveItems $effective;

    /**
     * Создаёт чтение слоёв.
     *
     * @param CharacterEffectiveItems|null $effective Резолвер предметов.
     *
     * @return void
     */
    public function __construct(?CharacterEffectiveItems $effective = null)
    {
        $this->effective = $effective ?? new CharacterEffectiveItems();
    }

    /**
     * Слои брони всех надетых строк с предметом.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $choices Выборы.
     * @param array<int, mixed> $inventory Строки.
     * @param array<int, int> $itemMana Мана строк по id.
     * @param array<int, array<string, mixed>> $runtimeDefense Временные прибавки к слотам защиты предметов.
     * @param FormulaContext|null $context Контекст характеристик листа или null.
     * @param array<int, array<string, mixed>> $stateSlots Слоты защиты от состояний.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     *
     * @throws CharacterInvalidException Если код или spec битый.
     */
    public function armor(
        CharacterRuleSlice $slice,
        array $choices,
        array $inventory,
        array $itemMana = [],
        array $runtimeDefense = [],
        ?FormulaContext $context = null,
        array $stateSlots = [],
    ): array {
        $layers = [];
        foreach ($inventory as $row) {
            $item = $this->equippedItem($slice, $choices, $row, $itemMana, $context);
            if ($item === null || !is_array($row)) {
                continue;
            }

            $code = is_string($row['ruleCode'] ?? null) ? $row['ruleCode'] : '';
            $boost = $this->runtimeBoost($code, $runtimeDefense);
            array_push(
                $layers,
                ...$this->armorOf($item, $boost, $this->stateSlots($code, $stateSlots)),
            );
        }

        return $layers;
    }

    /**
     * Слои профиля блока выбранной надетой строки.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $choices Выборы.
     * @param array<int, mixed> $inventory Строки.
     * @param int $inventoryId Id строки.
     * @param FormulaContext|null $context Контекст характеристик листа или null.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     *
     * @throws CharacterInvalidException Если строки, надетости или профиля нет.
     */
    public function block(
        CharacterRuleSlice $slice,
        array $choices,
        array $inventory,
        int $inventoryId,
        ?FormulaContext $context = null,
    ): array {
        $item = $this->equippedItem($slice, $choices, $this->rowById($inventory, $inventoryId), [], $context);
        $profile = $item?->getBlockProfile();
        if ($item === null || $profile === null) {
            $this->reject();
        }

        $layers = [$this->defense($profile->getDefense(), null, self::BLOCK_SOURCE, true)];
        foreach ($profile->getResistances() as $slot) {
            $layers[] = $this->resistance(
                $slot->getValue(),
                $slot->getDurability(),
                $slot->getSourceCode(),
                $slot->getDamageTypeCode(),
                true,
                $slot->isProtectsInternal(),
            );
        }

        return $layers;
    }

    /**
     * Надетый предмет после модификаторов. Custom и снятое — null.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $choices Выборы.
     * @param mixed $row Строка.
     * @param array<int, int> $itemMana Мана строк по id.
     * @param FormulaContext|null $context Контекст характеристик листа или null.
     *
     * @return ItemSpec|null Предмет или null.
     *
     * @throws CharacterInvalidException Если код заявлен и не находится.
     */
    private function equippedItem(
        CharacterRuleSlice $slice,
        array $choices,
        mixed $row,
        array $itemMana = [],
        ?FormulaContext $context = null,
    ): ?ItemSpec {
        if (!is_array($row) || ($row['equipped'] ?? false) !== true) {
            return null;
        }

        $code = $row['ruleCode'] ?? null;
        if (!is_string($code) || $code === '') {
            return null;
        }

        $modifierCodes = $this->modifierCodes($row['modifiers'] ?? null);
        foreach ($modifierCodes as $modifierCode) {
            $rule = $slice->findLive($modifierCode);
            $modifier = $rule?->getSpec();
            if ($rule === null || $rule->isSpecBroken() || !$modifier instanceof ItemModifierSpec) {
                $this->reject();
            }
        }

        $context = ($context ?? new FormulaContext())
            ->withItemMana($itemMana[(int) ($row['id'] ?? 0)] ?? 0);

        $item = $this->effective->forItem(
            $slice,
            $this->raceCode($choices),
            $this->abilities($choices),
            $code,
            $modifierCodes,
            $context,
        );
        if ($item === null) {
            $this->reject();
        }

        return $item;
    }

    /**
     * Код расы выборов.
     *
     * @param array<string, mixed> $choices Выборы.
     *
     * @return string|null Код или null.
     */
    private function raceCode(array $choices): ?string
    {
        $code = $choices['raceCode'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }

    /**
     * Способности выборов.
     *
     * @param array<string, mixed> $choices Выборы.
     *
     * @return array<int, array{ruleCode: string, level: int}> Способности.
     */
    private function abilities(array $choices): array
    {
        $rows = [];
        foreach (is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [] as $ability) {
            if (!is_array($ability) || !is_string($ability['ruleCode'] ?? null)) {
                continue;
            }

            $rows[] = [
                'ruleCode' => $ability['ruleCode'],
                'level' => is_int($ability['level'] ?? null) ? $ability['level'] : 0,
            ];
        }

        return $rows;
    }

    /**
     * Коды модификаторов строки.
     *
     * @param mixed $codes Коды или отсутствие ключа.
     *
     * @return array<int, string> Коды.
     *
     * @throws CharacterInvalidException Если список битый.
     */
    private function modifierCodes(mixed $codes): array
    {
        if ($codes === null || $codes === []) {
            return [];
        }

        if (!is_array($codes)) {
            $this->reject();
        }

        $result = [];
        foreach ($codes as $code) {
            if (!is_string($code) || $code === '') {
                $this->reject();
            }

            $result[] = $code;
        }

        return $result;
    }

    /**
     * Строка с id.
     *
     * @param array<int, mixed> $inventory Строки.
     * @param int $inventoryId Id.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws CharacterInvalidException Если строки нет.
     */
    private function rowById(array $inventory, int $inventoryId): array
    {
        foreach ($inventory as $row) {
            if (is_array($row) && ($row['id'] ?? null) === $inventoryId) {
                return $row;
            }
        }

        $this->reject();
    }

    /**
     * Временная прибавка к слотам защиты предмета.
     *
     * @param string $itemCode Код предмета.
     * @param array<int, array<string, mixed>> $rows Временные прибавки.
     *
     * @return DimensionalNumber|null Сумма или null.
     */
    private function runtimeBoost(string $itemCode, array $rows): ?DimensionalNumber
    {
        if ($itemCode === '') {
            return null;
        }

        $boost = null;
        foreach ($rows as $row) {
            if (($row['targetItemCode'] ?? null) !== $itemCode) {
                continue;
            }

            $value = is_array($row['value'] ?? null) ? $row['value'] : [];
            $base = $value['base'] ?? null;
            $size = $value['size'] ?? null;
            if (!is_int($base) || !is_int($size)) {
                continue;
            }

            $add = new DimensionalNumber($base, $size);
            $boost = $boost === null ? $add : $boost->add($add);
        }

        return $boost;
    }

    /**
     * Слоты защиты, которые состояния добавляют предмету.
     *
     * @param string $itemCode Код предмета.
     * @param array<int, array<string, mixed>> $rows Слоты.
     *
     * @return array<int, array<string, mixed>> Слоты этого предмета.
     */
    private function stateSlots(string $itemCode, array $rows): array
    {
        if ($itemCode === '') {
            return [];
        }

        $slots = [];
        foreach ($rows as $row) {
            $value = $row['value'] ?? null;
            if (($row['targetItemCode'] ?? null) !== $itemCode || !$value instanceof DimensionalNumber) {
                continue;
            }

            $slots[] = $row;
        }

        return $slots;
    }

    /**
     * Слоты брони предмета.
     *
     * @param ItemSpec $item Предмет.
     * @param DimensionalNumber|null $boost Прибавка к каждому слоту защиты.
     * @param array<int, array<string, mixed>> $stateSlots Слоты защиты от состояний.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     */
    private function armorOf(ItemSpec $item, ?DimensionalNumber $boost = null, array $stateSlots = []): array
    {
        $armor = $item->getArmor();
        if ($armor === null) {
            return [];
        }

        $layers = [];
        foreach ($armor->getDefenseSlots() as $slot) {
            $value = $boost === null ? $slot->getDefense() : $slot->getDefense()->add($boost);
            $layers[] = $this->defense(
                $value,
                $slot->getDurability(),
                $slot->getSourceCode(),
                false,
                $slot->isProtectsInternal(),
            );
        }

        foreach ($stateSlots as $slot) {
            $value = $slot['value'] ?? null;
            if (!$value instanceof DimensionalNumber) {
                continue;
            }

            $durability = $slot['durability'] ?? null;
            $sourceCode = $slot['sourceCode'] ?? null;
            $layers[] = $this->defense(
                $boost === null ? $value : $value->add($boost),
                is_int($durability) ? $durability : null,
                is_string($sourceCode) ? $sourceCode : null,
                false,
                ($slot['protectsInternal'] ?? false) === true,
            );
        }

        foreach ($armor->getResistanceSlots() as $slot) {
            $layers[] = $this->resistance(
                $slot->getValue(),
                $slot->getDurability(),
                $slot->getSourceCode(),
                $slot->getDamageTypeCode(),
                false,
                $slot->isProtectsInternal(),
            );
        }

        return $layers;
    }

    /**
     * Слой защиты.
     *
     * @param DimensionalNumber $value Пара.
     * @param int|null $durability Порог.
     * @param string|null $sourceCode Источник слота.
     * @param bool $fromBlock Слой блока.
     * @param bool $protectsInternal Держит ли внутренний урон.
     *
     * @return CharacterCombatLayer Слой.
     */
    private function defense(
        DimensionalNumber $value,
        ?int $durability,
        ?string $sourceCode,
        bool $fromBlock,
        bool $protectsInternal = false,
    ): CharacterCombatLayer {
        return new CharacterCombatLayer(
            'defense',
            $value,
            $durability,
            $this->source($sourceCode, $fromBlock),
            null,
            $protectsInternal,
        );
    }

    /**
     * Слой сопротивления.
     *
     * @param DimensionalNumber $value Пара.
     * @param int|null $durability Порог.
     * @param string|null $sourceCode Источник слота.
     * @param string|null $damageTypeCode Тип урона.
     * @param bool $fromBlock Слой блока.
     * @param bool $protectsInternal Держит ли внутренний урон.
     *
     * @return CharacterCombatLayer Слой.
     */
    private function resistance(
        DimensionalNumber $value,
        ?int $durability,
        ?string $sourceCode,
        ?string $damageTypeCode,
        bool $fromBlock,
        bool $protectsInternal = false,
    ): CharacterCombatLayer {
        return new CharacterCombatLayer(
            'resistance',
            $value,
            $durability,
            $this->source($sourceCode, $fromBlock),
            $damageTypeCode,
            $protectsInternal,
        );
    }

    /**
     * Пустой source блока становится «От блокирования».
     *
     * @param string|null $sourceCode Источник слота.
     * @param bool $fromBlock Слой блока.
     *
     * @return string Код.
     */
    private function source(?string $sourceCode, bool $fromBlock): string
    {
        if ($sourceCode !== null && $sourceCode !== '') {
            return $sourceCode;
        }

        return $fromBlock ? self::BLOCK_SOURCE : '';
    }

    /**
     * Отказ проекции.
     *
     * @return never
     *
     * @throws CharacterInvalidException Всегда.
     */
    private function reject(): never
    {
        throw new CharacterInvalidException('Character combat layers are invalid');
    }
}
