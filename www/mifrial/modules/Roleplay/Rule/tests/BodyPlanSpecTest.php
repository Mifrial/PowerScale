<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyPlanSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\SpeciesSpec;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Шаблон тела и тройное состояние `body_plan_code`.
 */
final class BodyPlanSpecTest extends TestCase
{
    /**
     * Шаблон разбирается списком частей.
     *
     * @return void
     */
    public function testBodyPlanIsParsed(): void
    {
        $read = RuleSpecs::read('body_plan', [
            'items' => [
                ['item_code' => 'skin', 'quantity' => 1],
                ['item_code' => 'ruka', 'quantity' => 2],
            ],
        ]);

        $spec = $read->getSpec();
        self::assertFalse($read->isBroken());
        self::assertInstanceOf(BodyPlanSpec::class, $spec);
        self::assertSame('body_plan', $spec->getRuleType());
        self::assertCount(2, $spec->getItems());
        self::assertSame('skin', $spec->getItems()[0]->getItemCode());
        self::assertSame(2, $spec->getItems()[1]->getQuantity());
    }

    /**
     * База шаблона читается вместе с частями и без неё даёт гуманоидную.
     *
     * @return void
     */
    public function testBodyBaseIsParsed(): void
    {
        $read = RuleSpecs::read('body_plan', [
            'items' => [],
            'base' => [
                'shape' => 'capsule',
                'width' => ['base' => 1, 'size' => 0],
                'depth' => ['base' => 1, 'size' => 0],
                'length' => ['base' => 3, 'size' => 0],
                'orientation' => 'facing',
            ],
        ]);

        $spec = $read->getSpec();
        self::assertFalse($read->isBroken());
        self::assertInstanceOf(BodyPlanSpec::class, $spec);
        self::assertSame('capsule', $spec->getBase()->getShape());
        self::assertSame(3, $spec->getBase()->getLength()?->getBase());
        self::assertSame('facing', $spec->getBase()->getOrientation());
        self::assertNull($spec->getBase()->getAngle());

        $default = RuleSpecs::read('body_plan', ['items' => []])->getSpec();
        self::assertInstanceOf(BodyPlanSpec::class, $default);
        self::assertSame('ellipse', $default->getBase()->getShape());
        self::assertSame(1, $default->getBase()->getWidth()->getBase());
    }

    /**
     * Капсула без длины и эллипс с длиной — битые формы.
     *
     * @return void
     */
    public function testWrongBodyBaseIsBroken(): void
    {
        $capsule = RuleSpecs::read('body_plan', [
            'items' => [],
            'base' => [
                'shape' => 'capsule',
                'width' => ['base' => 1, 'size' => 0],
                'depth' => ['base' => 1, 'size' => 0],
            ],
        ]);
        self::assertTrue($capsule->isBroken());

        $ellipse = RuleSpecs::read('body_plan', [
            'items' => [],
            'base' => [
                'shape' => 'ellipse',
                'width' => ['base' => 1, 'size' => 0],
                'depth' => ['base' => 1, 'size' => 0],
                'length' => ['base' => 3, 'size' => 0],
            ],
        ]);
        self::assertTrue($ellipse->isBroken());
    }

    /**
     * Вид без ключа наследует шаблон; ключ null отключает.
     *
     * @return void
     */
    public function testSpeciesBodyPlanIsTriState(): void
    {
        $inherited = RuleSpecs::read('species', ['abilities' => []])->getSpec();
        self::assertInstanceOf(SpeciesSpec::class, $inherited);
        self::assertFalse($inherited->isBodyPlanSpecified());
        self::assertNull($inherited->getBodyPlanCode());

        $disabled = RuleSpecs::read('species', ['body_plan_code' => null])->getSpec();
        self::assertInstanceOf(SpeciesSpec::class, $disabled);
        self::assertTrue($disabled->isBodyPlanSpecified());
        self::assertNull($disabled->getBodyPlanCode());
    }

    /**
     * Раса читает шаблон и отклонения.
     *
     * @return void
     */
    public function testRaceReadsPlanAndOverrides(): void
    {
        $read = RuleSpecs::read('race', [
            'body_plan_code' => 'winged',
            'body_item_overrides' => [
                ['item_code' => 'ruka', 'quantity' => 4],
                ['item_code' => 'noga', 'quantity' => 0],
            ],
        ]);

        $spec = $read->getSpec();
        self::assertInstanceOf(RaceSpec::class, $spec);
        self::assertTrue($spec->isBodyPlanSpecified());
        self::assertSame('winged', $spec->getBodyPlanCode());
        self::assertCount(2, $spec->getBodyItemOverrides());
        self::assertSame('ruka', $spec->getBodyItemOverrides()[0]->getItemCode());
        self::assertSame(4, $spec->getBodyItemOverrides()[0]->getQuantity());
        self::assertSame(0, $spec->getBodyItemOverrides()[1]->getQuantity());
    }

    /**
     * Не строка в `body_plan_code` — битая форма.
     *
     * @return void
     */
    public function testWrongBodyPlanShapeIsBroken(): void
    {
        $read = RuleSpecs::read('species', ['body_plan_code' => 5]);

        self::assertTrue($read->isBroken());
        self::assertNull($read->getSpec());
    }
}
