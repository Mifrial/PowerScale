<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterCombatLayer;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\CharacterCombatStateLayers;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Слои боя из эффектов состояний и выбранных кодов каталога.
 */
final class CharacterCombatStateLayersTest extends TestCase
{
    /**
     * Выбранный resistance даёт слой сопротивления магии от lineage.
     *
     * @return void
     */
    public function testSelectedResistanceAddsLayer(): void
    {
        $layers = $this->collect(['codes' => ['lineage-resistance']], 1);

        self::assertCount(1, $layers);
        self::assertSame('resistance', $layers[0]->getKind());
        self::assertSame(3, $layers[0]->getValue()->getBase());
        self::assertSame(0, $layers[0]->getValue()->getSize());
        self::assertNull($layers[0]->getDurability());
        self::assertSame('lineage', $layers[0]->getSourceCode());
        self::assertSame('magic', $layers[0]->getDamageTypeCode());
        self::assertFalse($layers[0]->isProtectsInternal());
    }

    /**
     * Выбранный defense даёт слой защиты с надёжностью.
     *
     * @return void
     */
    public function testSelectedDefenseAddsLayer(): void
    {
        $layers = $this->collect(['codes' => ['lineage-defense']], 1);

        self::assertCount(1, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame(4, $layers[0]->getValue()->getBase());
        self::assertSame(7, $layers[0]->getDurability());
        self::assertSame('lineage', $layers[0]->getSourceCode());
        self::assertNull($layers[0]->getDamageTypeCode());
    }

    /**
     * Выбранный defense_slot не даёт отдельного слоя, а адресует предмету слот.
     *
     * @return void
     */
    public function testSelectedDefenseSlotTargetsItem(): void
    {
        $parameters = ['codes' => ['lineage-defense-slot']];
        $sheet = $this->sheet($parameters, 1);
        $layers = (new CharacterCombatStateLayers())->collect($this->slice(), $sheet);
        $slots = (new CharacterCombatStateLayers())->itemSlots($this->slice(), $sheet);

        self::assertSame([], $layers);
        self::assertCount(1, $slots);
        self::assertSame('skin', $slots[0]['targetItemCode']);
        self::assertSame(4, $slots[0]['value']->getBase());
        self::assertSame(10, $slots[0]['durability']);
        self::assertSame('strengthening', $slots[0]['sourceCode']);
        self::assertFalse($slots[0]['protectsInternal']);
    }

    /**
     * Невыбранный код каталога слоя не даёт.
     *
     * @return void
     */
    public function testUnselectedCodeAddsNothing(): void
    {
        self::assertSame([], $this->collect(['codes' => []], 1));
    }

    /**
     * per_unit масштабирует значение на величину строки состояния.
     *
     * @return void
     */
    public function testPerUnitScalesValue(): void
    {
        $layers = $this->collect(['codes' => ['lineage-scaled']], 3);

        self::assertCount(1, $layers);
        self::assertSame(6, $layers[0]->getValue()->getBase());
        self::assertSame(0, $layers[0]->getValue()->getSize());
    }

    /**
     * Слои одного листа.
     *
     * @param array<string, mixed> $parameters Параметры строки состояния.
     * @param int $value Величина строки состояния.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     */
    private function collect(array $parameters, int $value): array
    {
        return (new CharacterCombatStateLayers())->collect($this->slice(), $this->sheet($parameters, $value));
    }

    /**
     * Лист с одной строкой lineage.
     *
     * @param array<string, mixed> $parameters Параметры строки.
     * @param int $value Величина строки.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(array $parameters, int $value): array
    {
        return ['stateFields' => ['lineage' => [
            'total' => $value,
            'rows' => [['value' => $value, 'parameters' => $parameters]],
        ]]];
    }

    /**
     * Срез с карточкой lineage.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [$this->lineage()], []);
    }

    /**
     * Карточка lineage: каталог сопротивления, защиты и масштабируемого сопротивления.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function lineage(): CharacterResolvedRule
    {
        $catalog = [
            'lineage-resistance' => [[
                'type' => 'resistance',
                'damage_type_code' => 'magic',
                'source_code' => 'lineage',
                'value' => ['base' => 3, 'size' => 0],
            ]],
            'lineage-defense' => [[
                'type' => 'defense',
                'source_code' => 'lineage',
                'durability' => 7,
                'value' => ['base' => 4, 'size' => 0],
            ]],
            'lineage-defense-slot' => [[
                'type' => 'defense_slot',
                'target_item_code' => 'skin',
                'source_code' => 'strengthening',
                'durability' => 10,
                'value' => ['base' => 4, 'size' => 0],
            ]],
            'lineage-scaled' => [[
                'type' => 'resistance',
                'damage_type_code' => 'magic',
                'source_code' => 'lineage',
                'per_unit' => true,
                'value' => ['base' => 2, 'size' => 0],
            ]],
        ];

        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, 'lineage', true, 'state', 'Lineage', '', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'parameters' => [['code' => 'codes', 'type' => 'code', 'default' => []]],
                'effects_by_code' => $catalog,
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
