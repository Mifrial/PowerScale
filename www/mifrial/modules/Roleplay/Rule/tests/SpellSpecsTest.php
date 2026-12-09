<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellStateEffect;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Spec\SpellSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Чтение эффектов заклинания.
 */
final class SpellSpecsTest extends TestCase
{
    /**
     * Эффект чувства разбирается с радиусом и значением.
     *
     * @return void
     */
    public function testSenseEffectIsParsed(): void
    {
        $spec = SpellSpecs::read([
            'spell' => [
                'power' => ['base' => 4, 'size' => -1],
                'control' => ['base' => 4, 'size' => 0],
                'duration' => ['type' => 'sustained', 'power' => ['base' => 4, 'size' => -1]],
                'effects' => [
                    [
                        'type' => 'sense',
                        'sense_code' => 'magic-sensation',
                        'status' => 'imprecise',
                        'radius' => ['from' => 'sustain_power'],
                        'value' => [
                            'from' => 'control',
                            'reference' => ['base' => 4, 'size' => 1],
                        ],
                    ],
                ],
            ],
        ]);

        $effects = $spec->getEffects();
        self::assertCount(1, $effects);
        $effect = $effects[0];
        self::assertInstanceOf(SpellSenseEffect::class, $effect);
        self::assertSame('sense', $effect->getType());
        self::assertSame('magic-sensation', $effect->getSenseCode());
        self::assertSame('imprecise', $effect->getStatus());
        self::assertSame('sustain_power', $effect->getRadius()?->getFrom());
        self::assertSame('control', $effect->getValue()?->getFrom());
        self::assertSame(4, $effect->getValue()?->getReference()?->getBase());
        self::assertSame(1, $effect->getValue()?->getReference()?->getSize());
    }

    /**
     * Эффект защиты разбирается с источником слоя и адресатом.
     *
     * @return void
     */
    public function testDefenseEffectIsParsed(): void
    {
        $spec = SpellSpecs::read([
            'spell' => [
                'duration' => ['type' => 'sustained'],
                'effects' => [[
                    'type' => 'defense',
                    'source_code' => 'magic-reinforcement',
                    'target_item_code' => 'wood-armor-item',
                    'value' => ['from' => 'sustain_power'],
                ]],
            ],
        ]);

        $effect = $spec->getEffects()[0];
        self::assertInstanceOf(SpellDefenseEffect::class, $effect);
        self::assertSame('defense', $effect->getType());
        self::assertSame('magic-reinforcement', $effect->getSourceCode());
        self::assertSame('wood-armor-item', $effect->getTargetItemCode());
        self::assertSame('sustain_power', $effect->getValue()->getFrom());
    }

    /**
     * Эффект защиты без источника слоя — отказ.
     *
     * @return void
     */
    public function testDefenseEffectRequiresSource(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read([
            'spell' => [
                'duration' => ['type' => 'sustained'],
                'effects' => [[
                    'type' => 'defense',
                    'source_code' => '',
                    'value' => ['from' => 'sustain_power'],
                ]],
            ],
        ]);
    }

    /**
     * Эффект состояния разбирается с источником единиц.
     *
     * @return void
     */
    public function testStateEffectIsParsed(): void
    {
        $spec = SpellSpecs::read([
            'spell' => [
                'duration' => ['type' => 'lingering', 'limit' => ['value' => 1, 'unit' => 'turn']],
                'effects' => [[
                    'type' => 'state',
                    'state_code' => 'blindness',
                    'value' => ['from' => 'power'],
                    'max' => 3,
                ]],
            ],
        ]);

        $effect = $spec->getEffects()[0];
        self::assertInstanceOf(SpellStateEffect::class, $effect);
        self::assertSame('state', $effect->getType());
        self::assertSame('blindness', $effect->getStateCode());
        self::assertSame('power', $effect->getValue()?->getFrom());
        self::assertSame(3, $effect->getMax());
    }

    /**
     * Пустой код состояния — отказ.
     *
     * @return void
     */
    public function testEmptyStateCodeIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read([
            'spell' => [
                'duration' => ['type' => 'lingering', 'limit' => ['value' => 1, 'unit' => 'turn']],
                'effects' => [['type' => 'state', 'state_code' => '']],
            ],
        ]);
    }

    /**
     * Без effects список пуст.
     *
     * @return void
     */
    public function testNoEffectsIsEmpty(): void
    {
        $spec = SpellSpecs::read($this->spell());

        self::assertSame([], $spec->getEffects());
    }

    /**
     * Неизвестный тип эффекта — отказ.
     *
     * @return void
     */
    public function testUnknownEffectTypeIsRejected(): void
    {
        $spell = $this->spell();
        $spell['spell']['effects'] = [['type' => 'damage']];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Неизвестный источник величины — отказ.
     *
     * @return void
     */
    public function testUnknownEffectSourceIsRejected(): void
    {
        $spell = $this->spell();
        $spell['spell']['effects'] = [
            [
                'type' => 'sense',
                'sense_code' => 'magic-sensation',
                'radius' => ['from' => 'volume'],
            ],
        ];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Пустой код чувства — отказ.
     *
     * @return void
     */
    public function testEmptySenseCodeIsRejected(): void
    {
        $spell = $this->spell();
        $spell['spell']['effects'] = [['type' => 'sense', 'sense_code' => '']];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Параметр без кода — отказ.
     *
     * @return void
     */
    public function testParameterSourceWithoutCodeIsRejected(): void
    {
        $spell = $this->spell();
        $spell['spell']['effects'] = [
            [
                'type' => 'sense',
                'sense_code' => 'magic-sensation',
                'value' => ['from' => 'parameter'],
            ],
        ];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Код параметра у не-параметрического источника — отказ.
     *
     * @return void
     */
    public function testParameterCodeOnOtherSourceIsRejected(): void
    {
        $spell = $this->spell();
        $spell['spell']['effects'] = [
            [
                'type' => 'sense',
                'sense_code' => 'magic-sensation',
                'radius' => ['from' => 'power', 'parameter_code' => 'x'],
            ],
        ];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Флаг сопротивления магии читается, по умолчанию false.
     *
     * @return void
     */
    public function testResistedByMagicIsParsed(): void
    {
        $spell = $this->spell();
        $spell['spell']['resisted_by_magic'] = true;
        self::assertTrue(SpellSpecs::read($spell)->isResistedByMagic());

        $plain = $this->spell();
        self::assertFalse(SpellSpecs::read($plain)->isResistedByMagic());
    }

    /**
     * Площадь-конус читается с размером от мощи.
     *
     * @return void
     */
    public function testAreaConeIsParsed(): void
    {
        $spell = $this->spell();
        $spell['spell']['targeting'] = 'area';
        $spell['spell']['area'] = ['shape' => 'cone', 'size' => ['from' => 'power']];

        $spec = SpellSpecs::read($spell);

        self::assertSame('area', $spec->getTargeting());
        self::assertSame('cone', $spec->getArea()?->getShape());
        self::assertSame('power', $spec->getArea()?->getSize()->getFrom());
    }

    /**
     * Цель-area без формы площади отклоняется.
     *
     * @return void
     */
    public function testAreaRequiresShape(): void
    {
        $spell = $this->spell();
        $spell['spell']['targeting'] = 'area';

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Площадь без targeting area отклоняется.
     *
     * @return void
     */
    public function testAreaRequiresAreaTargeting(): void
    {
        $spell = $this->spell();
        $spell['spell']['area'] = ['shape' => 'cone', 'size' => ['from' => 'power']];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Неизвестная форма площади отклоняется.
     *
     * @return void
     */
    public function testAreaRejectsUnknownShape(): void
    {
        $spell = $this->spell();
        $spell['spell']['targeting'] = 'area';
        $spell['spell']['area'] = ['shape' => 'sphere', 'size' => ['from' => 'power']];

        $this->expectException(RuleSpecShapeException::class);

        SpellSpecs::read($spell);
    }

    /**
     * Ступени урона читаются из power_modify_steps, старого steps — как запасной вариант.
     *
     * @return void
     */
    public function testDamageStepsUsePowerModifySteps(): void
    {
        $spec = SpellSpecs::read([
            'spell' => [
                'damage' => [
                    'damage_type_code' => 'fire',
                    'experience_keyword_code' => 'pyromancy',
                    'power_modify_steps' => [
                        ['min_experience' => 0, 'modify' => 3],
                        ['min_experience' => 10, 'modify' => 4],
                    ],
                ],
            ],
        ]);

        $steps = $spec->getDamage()?->getSteps();
        self::assertNotNull($steps);
        self::assertCount(2, $steps);
        self::assertSame(0, $steps[0]->getMinExperience());
        self::assertSame(3, $steps[0]->getModify());
        self::assertSame(10, $steps[1]->getMinExperience());
        self::assertSame(4, $steps[1]->getModify());
    }

    /**
     * Минимальная карточка заклинания.
     *
     * @return array<string, mixed> Документ.
     */
    private function spell(): array
    {
        return [
            'spell' => [
                'power' => ['base' => 4, 'size' => -1],
                'control' => ['base' => 4, 'size' => 0],
                'duration' => ['type' => 'sustained'],
            ],
        ];
    }
}
