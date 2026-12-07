<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageAccessGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseSlotEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResistanceEffect;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Spec\AbilityGrants;
use Mifrial\Roleplay\Rule\Spec\RootSpecs;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Модель родословной: каталог эффектов, code-параметр, resistance/defense и гранты.
 */
final class LineageModelSpecTest extends TestCase
{
    /**
     * Каталог эффектов и code-параметр разбираются.
     *
     * @return void
     */
    public function testCatalogAndCodeParameterAreParsed(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'parameters' => [
                ['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []],
                ['code' => 'duration', 'type' => 'duration', 'default' => 2],
            ],
            'effects_by_code' => [
                'lineage-strength' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => 3,
                ]],
                'lineage-resistance' => [[
                    'type' => 'resistance',
                    'damage_type_code' => 'magic-damage',
                    'value' => ['base' => 3, 'size' => 0],
                    'source_code' => 'lineage',
                ]],
                'lineage-defense' => [[
                    'type' => 'defense_slot',
                    'target_item_code' => 'skin',
                    'value' => ['base' => 4, 'size' => 0],
                    'durability' => 10,
                    'source_code' => 'strengthening',
                ]],
            ],
        ]);

        $catalog = $spec->getEffectsByCode();
        self::assertSame(
            ['lineage-strength', 'lineage-resistance', 'lineage-defense'],
            array_keys($catalog),
        );
        self::assertInstanceOf(CharacteristicModifyEffect::class, $catalog['lineage-strength'][0]);
        self::assertInstanceOf(DefenseSlotEffect::class, $catalog['lineage-defense'][0]);

        $codes = $spec->getParameters()[0];
        self::assertSame('code', $codes->getType());
        self::assertSame(2, $codes->getMaxChoices());
        self::assertSame([], $codes->getDefault());
        self::assertNull($spec->getParameters()[1]->getMaxChoices());
    }

    /**
     * active складывает базовые эффекты с выбранными кодами.
     *
     * @return void
     */
    public function testActiveEffectsUseSelectedCodes(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'effects' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'endurance',
                'amount' => 1,
            ]],
            'parameters' => [['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []]],
            'effects_by_code' => [
                'lineage-strength' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => 3,
                ]],
                'lineage-dexterity' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'dexterity',
                    'amount' => 3,
                ]],
            ],
        ]);

        $effects = StateEffects::active($spec, ['codes' => ['lineage-strength', 'lineage-dexterity']]);
        self::assertCount(3, $effects);

        $without = StateEffects::active($spec, []);
        self::assertCount(1, $without);
    }

    /**
     * Пустой каталог или пустой список эффектов — отказ формы.
     *
     * @return void
     */
    public function testEmptyCatalogIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'effects_by_code' => [],
        ]);
    }

    /**
     * Код без эффектов — отказ формы.
     *
     * @return void
     */
    public function testEmptyCatalogListIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'effects_by_code' => ['lineage-strength' => []],
        ]);
    }

    /**
     * max_choices у не-code параметра — отказ формы.
     *
     * @return void
     */
    public function testMaxChoicesOnIntIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'parameters' => [['code' => 'duration', 'type' => 'int', 'max_choices' => 1]],
        ]);
    }

    /**
     * Дефолт code-параметра не список строк — отказ формы.
     *
     * @return void
     */
    public function testBrokenCodeDefaultIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'parameters' => [['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => 'x']],
            'effects_by_code' => ['lineage-strength' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'amount' => 3,
            ]]],
        ]);
    }

    /**
     * resistance и defense читают размерную пару и источник.
     *
     * @return void
     */
    public function testResistanceAndDefenseAreParsed(): void
    {
        $effects = StateEffects::list([
            'effects' => [
                [
                    'type' => 'resistance',
                    'damage_type_code' => 'magic-damage',
                    'value' => ['base' => 3, 'size' => 0],
                    'source_code' => 'lineage',
                    'protects_internal' => true,
                ],
                [
                    'type' => 'defense',
                    'value' => ['base' => 4, 'size' => 0],
                    'durability' => null,
                    'source_code' => 'lineage',
                ],
            ],
        ]);

        self::assertInstanceOf(ResistanceEffect::class, $effects[0]);
        self::assertSame('magic-damage', $effects[0]->getDamageTypeCode());
        self::assertInstanceOf(DimensionalNumber::class, $effects[0]->getValue());
        self::assertSame(3, $effects[0]->getValue()->getBase());
        self::assertSame('lineage', $effects[0]->getSourceCode());
        self::assertTrue($effects[0]->isProtectsInternal());

        self::assertInstanceOf(DefenseEffect::class, $effects[1]);
        self::assertSame(4, $effects[1]->getValue()->getBase());
        self::assertNull($effects[1]->getDurability());
        self::assertSame('lineage', $effects[1]->getSourceCode());
    }

    /**
     * Без source_code или типа урона эффект не читается.
     *
     * @return void
     */
    public function testResistanceWithoutSourceIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        StateEffects::list([
            'effects' => [[
                'type' => 'resistance',
                'damage_type_code' => 'magic-damage',
                'value' => ['base' => 3, 'size' => 0],
                'source_code' => '',
            ]],
        ]);
    }

    /**
     * negative durability — отказ.
     *
     * @return void
     */
    public function testNegativeDurabilityIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        StateEffects::list([
            'effects' => [[
                'type' => 'defense',
                'value' => ['base' => 4, 'size' => 0],
                'durability' => -1,
                'source_code' => 'lineage',
            ]],
        ]);
    }

    /**
     * Гранты родословной читаются.
     *
     * @return void
     */
    public function testLineageGrantsAreParsed(): void
    {
        $grants = AbilityGrants::flat([
            'grants' => [
                ['type' => 'lineage_access', 'codes' => ['lineage-strength']],
                ['type' => 'lineage_modify', 'x' => 2, 'n' => 2, 't' => 0, 'codes' => ['lineage-magic']],
                ['type' => 'lineage_modify'],
                ['type' => 'lineage_modify', 'x_add' => 1, 'n_factor' => 2],
            ],
        ]);

        self::assertInstanceOf(LineageAccessGrant::class, $grants[0]);
        self::assertSame(['lineage-strength'], $grants[0]->getCodes());
        self::assertTrue($grants[0]->isPermanent());

        self::assertInstanceOf(LineageModifyGrant::class, $grants[1]);
        self::assertSame(2, $grants[1]->getX());
        self::assertSame(2, $grants[1]->getN());
        self::assertSame(0, $grants[1]->getT());
        self::assertSame(['lineage-magic'], $grants[1]->getCodes());

        self::assertNull($grants[2]->getX());
        self::assertSame([], $grants[2]->getCodes());

        self::assertSame(1, $grants[3]->getXAdd());
        self::assertSame(2, $grants[3]->getNFactor());
    }

    /**
     * Одновременные x и x_add (как и n и n_factor) — отказ.
     *
     * @return void
     */
    public function testOverrideAndRelativeEditConflictIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat(['grants' => [['type' => 'lineage_modify', 'x' => 2, 'x_add' => 1]]]);
    }

    /**
     * Одновременные n и n_factor — отказ.
     *
     * @return void
     */
    public function testDurationOverrideAndFactorConflictIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat(['grants' => [['type' => 'lineage_modify', 'n' => 2, 'n_factor' => 2]]]);
    }

    /**
     * Отрицательная прибавка и множитель меньше единицы — отказ.
     *
     * @return void
     */
    public function testInvalidRelativeEditsAreRejected(): void
    {
        foreach ([['x_add' => -1], ['n_factor' => 0]] as $row) {
            try {
                AbilityGrants::flat(['grants' => [['type' => 'lineage_modify'] + $row]]);
                self::fail('Ожидался отказ для ' . json_encode($row));
            } catch (RuleSpecShapeException) {
                self::assertTrue(true);
            }
        }
    }

    /**
     * Повтор кода в гранте — отказ.
     *
     * @return void
     */
    public function testDuplicateGrantCodeIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat([
            'grants' => [['type' => 'lineage_access', 'codes' => ['lineage-strength', 'lineage-strength']]],
        ]);
    }

    /**
     * x меньше единицы — отказ.
     *
     * @return void
     */
    public function testZeroXIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat(['grants' => [['type' => 'lineage_modify', 'x' => 0]]]);
    }
}
