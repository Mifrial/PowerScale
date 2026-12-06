<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Форма spell_upgrade: дальность и её сочетания.
 */
final class SpellUpgradeSpecTest extends TestCase
{
    /**
     * Дальность разбирается в шаги мощи и добавку контроля.
     *
     * @return void
     */
    public function testRangeIsParsed(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 0,
            'keyword_codes' => ['nolomancy'],
            'range' => ['power_per_step' => 1, 'control_base' => 2],
        ]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        $range = $this->effect($spec->getBase()->getSpellUpgrade(), 'range');
        self::assertNotNull($range);
        self::assertSame(1, $range->getPowerPerStep());
        self::assertSame(2, $range->getControlBase());
    }

    /**
     * Нулевой шаг мощи или отрицательный контроль ломают форму.
     *
     * @return void
     */
    public function testDegenerateRangeIsBroken(): void
    {
        $zeroStep = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 0,
            'range' => ['power_per_step' => 0, 'control_base' => 2],
        ]));
        $negativeControl = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 0,
            'range' => ['power_per_step' => 1, 'control_base' => -1],
        ]));

        self::assertTrue($zeroStep->isBroken());
        self::assertTrue($negativeControl->isBroken());
    }

    /**
     * Одно значение не может быть и пробитием, и дальностью.
     *
     * @return void
     */
    public function testRangeWithPenetrationIsBroken(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 1,
            'resistance_penetration_per_step' => 1,
            'range' => ['power_per_step' => 1, 'control_base' => 2],
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Заём ресурса и any_spell разбираются.
     *
     * @return void
     */
    public function testResourceSpendIsParsed(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 0,
            'any_spell' => true,
            'resource_spend' => [
                'resource_kind' => 'item_mana',
                'power_per_spend' => 2,
                'control_per_spend' => -1,
            ],
        ]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        $upgrade = $spec->getBase()->getSpellUpgrade();
        self::assertNotNull($upgrade);
        self::assertSame('any', $upgrade->getScope()?->getSpell());
        self::assertSame('any', $upgrade->getScope()?->getPath());
        $resource = $this->effect($upgrade, 'resource_spend');
        self::assertNotNull($resource);
        self::assertSame('item_mana', $resource->getResourceKind());
        self::assertSame(2, $resource->getPowerPerSpend());
        self::assertSame(-1, $resource->getControlPerSpend());
    }

    /**
     * Вырожденный заём ломает форму.
     *
     * @return void
     */
    public function testDegenerateResourceSpendIsBroken(): void
    {
        foreach ([
            ['resource_kind' => 'item_mana', 'power_per_spend' => 0, 'control_per_spend' => -1],
            ['resource_kind' => 'item_mana', 'power_per_spend' => 2, 'control_per_spend' => 1],
            ['resource_kind' => 'mana', 'power_per_spend' => 2, 'control_per_spend' => -1],
        ] as $resource) {
            $read = RuleSpecs::read('ability', $this->skill([
                'action_point_delta' => 0,
                'resource_spend' => $resource,
            ]));
            self::assertTrue($read->isBroken(), json_encode($resource));
        }
    }

    /**
     * Заём не сочетается с дальностью и пробитием.
     *
     * @return void
     */
    public function testResourceSpendWithRangeIsBroken(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 0,
            'resource_spend' => [
                'resource_kind' => 'item_mana',
                'power_per_spend' => 2,
                'control_per_spend' => -1,
            ],
            'range' => ['power_per_step' => 1, 'control_base' => 2],
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Пакетная форма разбирается в эффекты и scope.
     *
     * @return void
     */
    public function testPackageIsParsed(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'activation' => 'cast',
            'effects' => [
                ['type' => 'action_points', 'value' => 1],
                ['type' => 'check_advantage', 'value' => 2, 'source' => 'horns'],
                ['type' => 'resistance_penetration', 'value' => 2, 'per_step' => true],
            ],
            'scope' => ['spell' => 'any', 'path' => 'any', 'keywords' => ['nolomancy']],
            'steps' => ['required_power_per_step' => 1],
        ]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        $upgrade = $spec->getBase()->getSpellUpgrade();
        self::assertNotNull($upgrade);
        self::assertSame('cast', $upgrade->getActivation());
        self::assertCount(3, $upgrade->getEffects());
        self::assertSame('any', $upgrade->getScope()?->getSpell());
        self::assertSame('any', $upgrade->getScope()?->getPath());
        self::assertSame(['nolomancy'], $upgrade->getScope()?->getKeywords());
        self::assertSame(1, $upgrade->getSteps()?->getRequiredPowerPerStep());
    }

    /**
     * Пошаговое пробитие требует блок steps.
     *
     * @return void
     */
    public function testPerStepPenetrationRequiresSteps(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'effects' => [['type' => 'resistance_penetration', 'value' => 2, 'per_step' => true]],
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Потолок зарядов допустим только в пассивном пакете.
     *
     * @return void
     */
    public function testChargeCapRequiresPassiveActivation(): void
    {
        $cap = [
            'type' => 'charge_cap',
            'base' => 2,
            'experience_keyword_code' => 'electromancy',
            'steps' => [],
        ];
        $cast = RuleSpecs::read('ability', $this->skill([
            'activation' => 'cast',
            'effects' => [$cap],
        ]));
        $passiveWithExtra = RuleSpecs::read('ability', $this->skill([
            'activation' => 'passive',
            'effects' => [$cap, ['type' => 'action_points', 'value' => 1]],
        ]));
        $passive = RuleSpecs::read('ability', $this->skill([
            'activation' => 'passive',
            'effects' => [$cap],
        ]));

        self::assertTrue($cast->isBroken());
        self::assertTrue($passiveWithExtra->isBroken());
        self::assertFalse($passive->isBroken(), (string) $passive->getShapeKey());
    }

    /**
     * Старая плоская форма читается адаптером.
     *
     * @return void
     */
    public function testLegacyFlatIsAdapted(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'action_point_delta' => 1,
            'check_advantage' => 1,
            'resistance_penetration_per_step' => 2,
            'any_path' => true,
        ]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        $upgrade = $spec->getBase()->getSpellUpgrade();
        self::assertNotNull($upgrade);
        self::assertSame('cast', $upgrade->getActivation());
        self::assertSame('any', $upgrade->getScope()?->getPath());
        self::assertSame(1, $upgrade->getSteps()?->getRequiredPowerPerStep());
        self::assertCount(3, $upgrade->getEffects());
    }

    /**
     * Смешивать пакет и старые поля нельзя.
     *
     * @return void
     */
    public function testMixedPackageAndLegacyIsBroken(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            'effects' => [['type' => 'action_points', 'value' => 1]],
            'action_point_delta' => 1,
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Инструмент не принимает пошаговое пробитие.
     *
     * @return void
     */
    public function testInstrumentRejectsPerStepPenetration(): void
    {
        $read = RuleSpecs::read('item', [
            'category' => 'equipment',
            'spell_effects' => [
                ['type' => 'resistance_penetration', 'value' => 4, 'per_step' => true],
            ],
        ]);

        self::assertTrue($read->isBroken());
    }

    /**
     * Первый эффект указанного типа.
     *
     * @param \Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgrade|null $upgrade Пакет.
     * @param string $type Тип.
     *
     * @return \Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect|null Эффект.
     */
    private function effect($upgrade, string $type)
    {
        foreach ($upgrade?->getEffects() ?? [] as $effect) {
            if ($effect->getType() === $type) {
                return $effect;
            }
        }

        return null;
    }

    /**
     * Минимальная карточка навыка с улучшением.
     *
     * @param array<string, mixed> $upgrade Улучшение.
     *
     * @return array<string, mixed> Документ spec.
     */
    private function skill(array $upgrade): array
    {
        return [
            'type' => 'skill',
            'study' => ['paths' => 'any'],
            'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
            'grants' => [],
            'multiple' => true,
            'domain_ref' => 'magic-path',
            'requirements' => [],
            'spell_upgrade' => $upgrade,
            'parent_ability_code' => null,
        ];
    }
}
