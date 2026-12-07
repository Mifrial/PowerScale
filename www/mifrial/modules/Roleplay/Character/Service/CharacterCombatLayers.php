<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Roleplay\Character\Dto\CharacterCombatLayer;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterCombatLayers;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Service\Save\CharacterItemInstances;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Проекция боевых слоёв. Строку персонажа не пишет.
 */
final class CharacterCombatLayers implements ICharacterCombatLayers
{
    private readonly CharacterCombatItemLayers $items;

    private readonly CharacterCombatGrantLayers $grants;

    private readonly CharacterCombatStateLayers $states;

    /**
     * Создаёт проекцию.
     *
     * @param ICharacterRuleSlices $slices Срез ревизии.
     * @param ICharacterFormulaContexts $contexts Контекст листа.
     * @param IFormulaEvaluations $evaluations Расчёт формул.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterRuleSlices $slices,
        ICharacterFormulaContexts $contexts,
        IFormulaEvaluations $evaluations,
    ) {
        $this->items = new CharacterCombatItemLayers();
        $this->grants = new CharacterCombatGrantLayers($contexts, $evaluations, new CharacterRaceAbilityCodes());
        $this->states = new CharacterCombatStateLayers();
    }

    /**
     * Собирает слои брони, выбранного блока и грантов сопротивления.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия правил.
     * @param array<string, mixed> $sheet Документ листа.
     * @param array<string, mixed> $choices Документ выборов.
     * @param int|null $blockInventoryId Id надетой строки блока.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     *
     * @throws CharacterInvalidException Если документ или код правила битый.
     * @throws CharacterNotFoundException Если ревизии нет.
     */
    public function project(
        int $spaceId,
        int $rulesRevision,
        array $sheet,
        array $choices,
        ?int $blockInventoryId = null,
    ): array {
        $slice = $this->slices->get($spaceId, $rulesRevision);
        $choices = (new CharacterItemInstances())->preview($slice, $choices, false)['choices'];
        $choices = $this->withEffectiveLevels($choices, $sheet);
        $inventory = $this->inventory($choices);
        $this->assertIds($inventory);
        $itemMana = $this->itemMana($sheet);
        $runtime = is_array($sheet['runtimeDefense'] ?? null) ? $sheet['runtimeDefense'] : [];
        $context = (new CharacterSheetFormulaContext())->optional($sheet);
        $stateSlots = $this->states->itemSlots($slice, $sheet);
        $layers = $this->items->armor($slice, $choices, $inventory, $itemMana, $runtime, $context, $stateSlots);
        if ($blockInventoryId !== null) {
            array_push($layers, ...$this->items->block($slice, $choices, $inventory, $blockInventoryId, $context));
        }

        array_push($layers, ...$this->grants->collect($slice, $sheet, $choices));
        array_push($layers, ...$this->states->collect($slice, $sheet));
        array_push($layers, ...$this->runtimeDefense($runtime));

        return $layers;
    }

    /**
     * Временные слои защиты из поддержанных заклинаний без адресата.
     *
     * Прибавки к слотам предмета уже разложены по строкам брони.
     *
     * @param array<int, mixed> $rows Строки `sheet.runtimeDefense`.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     */
    private function runtimeDefense(array $rows): array
    {
        $layers = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $target = $row['targetItemCode'] ?? null;
            if (is_string($target) && $target !== '') {
                continue;
            }

            $value = is_array($row['value'] ?? null) ? $row['value'] : [];
            $base = $value['base'] ?? null;
            $size = $value['size'] ?? null;
            if (!is_int($base) || !is_int($size)) {
                continue;
            }

            $source = $row['sourceCode'] ?? null;
            $layers[] = new CharacterCombatLayer(
                'defense',
                new DimensionalNumber($base, $size),
                null,
                is_string($source) ? $source : '',
                null,
            );
        }

        return $layers;
    }

    /**
     * Уровни способностей листа (требования уже учтены).
     *
     * @param array<string, mixed> $choices Выборы.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, mixed> Выборы.
     */
    private function withEffectiveLevels(array $choices, array $sheet): array
    {
        $levels = is_array($sheet['abilityLevels'] ?? null) ? $sheet['abilityLevels'] : [];
        if ($levels === [] || !is_array($choices['abilities'] ?? null)) {
            return $choices;
        }

        foreach ($choices['abilities'] as $index => $ability) {
            if (!is_array($ability) || !is_string($ability['ruleCode'] ?? null)) {
                continue;
            }

            $level = $levels[$ability['ruleCode']] ?? null;
            if (is_int($level)) {
                $choices['abilities'][$index]['level'] = $level;
            }
        }

        return $choices;
    }

    /**
     * Мана строк `sheet.items` по id инвентаря.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, int> Id → мана.
     */
    private function itemMana(array $sheet): array
    {
        $mana = [];
        foreach (is_array($sheet['items'] ?? null) ? $sheet['items'] : [] as $key => $row) {
            if (!is_string($key) || !is_array($row)) {
                continue;
            }

            $value = $row['mana'] ?? null;
            $id = $row['inventoryId'] ?? null;
            if (is_int($id) && is_int($value)) {
                $mana[$id] = max(0, $value);
            }
        }

        return $mana;
    }

    /**
     * Список инвентаря.
     *
     * @param array<string, mixed> $choices Выборы.
     *
     * @return array<int, mixed> Строки.
     *
     * @throws CharacterInvalidException Если список битый.
     */
    private function inventory(array $choices): array
    {
        $inventory = $choices['inventory'] ?? [];
        if (!is_array($inventory)) {
            throw new CharacterInvalidException('Character combat layers are invalid');
        }

        return $inventory;
    }

    /**
     * Повтор id отклоняется.
     *
     * @param array<int, mixed> $inventory Строки.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если id повторяется или битый.
     */
    private function assertIds(array $inventory): void
    {
        $seen = [];
        foreach ($inventory as $row) {
            if (!is_array($row)) {
                throw new CharacterInvalidException('Character combat layers are invalid');
            }

            if (!array_key_exists('id', $row)) {
                continue;
            }

            $id = $row['id'];
            if (!is_int($id) || isset($seen[$id])) {
                throw new CharacterInvalidException('Character combat layers are invalid');
            }

            $seen[$id] = true;
        }
    }
}
