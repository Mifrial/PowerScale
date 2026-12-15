<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyBaseSpec;
use PHPUnit\Framework\TestCase;

/**
 * Резолвер тела: рост, база и сдвиг размера чертами.
 */
final class CharacterBodyTest extends TestCase
{
    /**
     * Без шаблона тела действует гуманоидная база.
     *
     * @return void
     */
    public function testNoPlanGivesHumanoidBase(): void
    {
        $body = (new CharacterBody())->resolve($this->slice([]), null, [], null);

        self::assertSame(BodyBaseSpec::SHAPE_ELLIPSE, $body['base']->getShape());
        self::assertSame(1, $body['base']->getWidth()->getBase());
        self::assertSame(0, $body['base']->getWidth()->getSize());
        self::assertSame(9, $body['height']->getBase());
        self::assertSame(-3, $body['height']->getSize());
    }

    /**
     * Капсула из шаблона сохраняет длину и ориентацию.
     *
     * @return void
     */
    public function testCapsulePlanIsUsed(): void
    {
        $slice = $this->slice([
            $this->rule('wolf-plan', 'body_plan', [
                'items' => [],
                'base' => [
                    'shape' => 'capsule',
                    'width' => ['base' => 1, 'size' => -1],
                    'depth' => ['base' => 1, 'size' => -1],
                    'length' => ['base' => 3, 'size' => 0],
                    'orientation' => 'facing',
                ],
            ]),
            $this->rule('wolf', 'race', [
                'cost_os' => 0,
                'body_plan_code' => 'wolf-plan',
                'characteristics' => [],
                'abilities' => [],
            ]),
        ]);

        $body = (new CharacterBody())->resolve($slice, 'wolf', [], null);

        self::assertSame(BodyBaseSpec::SHAPE_CAPSULE, $body['base']->getShape());
        self::assertSame(3, $body['base']->getLength()?->getBase());
        self::assertSame('facing', $body['base']->getOrientation());
    }

    /**
     * Габарит движения: каждая ось базы на размер меньше.
     *
     * @return void
     */
    public function testClearanceShrinksBaseOneSize(): void
    {
        $base = BodyBaseSpec::humanoid();
        $clearance = CharacterBody::clearance($base);

        self::assertSame(BodyBaseSpec::SHAPE_ELLIPSE, $clearance->getShape());
        self::assertSame([1, -1], [$clearance->getWidth()->getBase(), $clearance->getWidth()->getSize()]);
        self::assertSame([1, -1], [$clearance->getDepth()->getBase(), $clearance->getDepth()->getSize()]);
        self::assertNull($clearance->getLength());
    }

    /**
     * Капсула сохраняет длину и форму, уменьшая обе оси и длину.
     *
     * @return void
     */
    public function testClearanceKeepsCapsuleShape(): void
    {
        $base = new BodyBaseSpec(
            BodyBaseSpec::SHAPE_CAPSULE,
            new \Mifrial\Roleplay\Rule\Value\DimensionalNumber(1, -1),
            new \Mifrial\Roleplay\Rule\Value\DimensionalNumber(1, -1),
            new \Mifrial\Roleplay\Rule\Value\DimensionalNumber(3, 0),
            BodyBaseSpec::ORIENTATION_FACING,
        );
        $clearance = CharacterBody::clearance($base);

        self::assertSame(BodyBaseSpec::SHAPE_CAPSULE, $clearance->getShape());
        self::assertSame(BodyBaseSpec::ORIENTATION_FACING, $clearance->getOrientation());
        self::assertSame([1, -2], [$clearance->getWidth()->getBase(), $clearance->getWidth()->getSize()]);
        self::assertSame([3, -1], [$clearance->getLength()?->getBase(), $clearance->getLength()?->getSize()]);
    }

    /**
     * Радиус габарита и сдвиг осторожного движения округляются вверх.
     *
     * @return void
     */
    public function testClearanceRadiusShift(): void
    {
        self::assertSame(16, CharacterBody::clearanceRadius(32));
        self::assertSame(8, CharacterBody::shiftRadius(16, -1));
        self::assertSame(1, CharacterBody::shiftRadius(1, -1));
        self::assertSame(32, CharacterBody::shiftRadius(16, 1));
    }

    /**
     * Автоматические и купленные `base_size_delta` складываются.
     *
     * @return void
     */
    public function testDeltasFromAutomaticAndPurchasedAbilitiesAddUp(): void
    {
        $slice = $this->slice([
            $this->ability('small-base', ['type' => 'trait', 'base_size_delta' => -1]),
            $this->ability('wide-base', ['type' => 'trait', 'base_size_delta' => 1]),
            $this->ability('tiny-base', ['type' => 'trait', 'base_size_delta' => -1]),
            $this->rule('shvach', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [['ability_code' => 'small-base', 'automatic' => true]],
            ]),
        ]);

        $body = (new CharacterBody())->resolve($slice, 'shvach', ['tiny-base' => 1], null);

        self::assertSame(-2, $body['base']->getWidth()->getSize());

        $offered = (new CharacterBody())->resolve($slice, 'shvach', ['wide-base' => 0], null);
        self::assertSame(-1, $offered['base']->getWidth()->getSize());
    }

    /**
     * Выбранный рост проходит через `CharacterHeight`.
     *
     * @return void
     */
    public function testHeightChoiceIsClampedByRaceRange(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [],
                'height' => [
                    'min' => ['base' => 1, 'size' => 0],
                    'avg' => ['base' => 1, 'size' => 0],
                    'max' => ['base' => 2, 'size' => 0],
                ],
            ]),
        ]);

        $body = (new CharacterBody())->resolve($slice, 'human', [], ['base' => 9, 'size' => 9]);

        self::assertSame(2, $body['height']->getBase());
        self::assertSame(0, $body['height']->getSize());
    }

    /**
     * @param array<int, CharacterResolvedRule> $live Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $live): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $live, []);
    }

    /**
     * @param string $code Код.
     * @param array<string, mixed> $spec Spec.
     *
     * @return CharacterResolvedRule Способность.
     */
    private function ability(string $code, array $spec): CharacterResolvedRule
    {
        return $this->rule($code, 'ability', $spec);
    }

    /**
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Документ.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
