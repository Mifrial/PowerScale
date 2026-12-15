<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Service\GameCheckRoll;
use Mifrial\Roleplay\Game\Service\GameLethalWounds;
use Mifrial\Roleplay\Game\Service\GameMechanicResolver;
use Mifrial\Roleplay\Game\Service\GameStateScale;
use Mifrial\Roleplay\Game\Service\GameStrikeConsequenceStates;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanicEngine;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Spec\RootSpecs;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Поиск летальных ран и гейт смерти по листу.
 */
final class GameLethalWoundsTest extends TestCase
{
    /**
     * Смерть видна по строке состояния-маркера.
     *
     * @return void
     */
    public function testIsDeadFromState(): void
    {
        $sheet = ['states' => [['stateRuleCode' => 'dead', 'value' => 1]]];

        self::assertTrue($this->wounds()->isDead($this->slice(), $sheet));
    }

    /**
     * Без строки смерти персонаж жив.
     *
     * @return void
     */
    public function testIsDeadWithoutState(): void
    {
        self::assertFalse($this->wounds()->isDead($this->slice(), ['states' => []]));
    }

    /**
     * Сила берётся у худшей летальной строки.
     *
     * @return void
     */
    public function testLethalStrengthTakesMax(): void
    {
        $sheet = ['states' => [
            $this->maimRow(3),
            $this->maimRow(9),
            $this->maimRow(4),
        ]];

        self::assertSame(9, $this->wounds()->lethalStrength($this->slice(), $sheet));
    }

    /**
     * Код худшей раны сохраняется.
     *
     * @return void
     */
    public function testLethalWoundKeepsCode(): void
    {
        $wound = $this->wounds()->lethalWound($this->slice(), ['states' => [$this->maimRow(5)]]);

        self::assertNotNull($wound);
        self::assertSame('maim', $wound['code']);
        self::assertSame(5, $wound['strength']);
    }

    /**
     * Нелетальные строки не считаются.
     *
     * @return void
     */
    public function testLethalStrengthIgnoresNonLethal(): void
    {
        $row = $this->maimRow(5);
        $row['maim']['lethal'] = false;

        self::assertNull($this->wounds()->lethalStrength($this->slice(), ['states' => [$row]]));
    }

    /**
     * Без строк летальных ран нет.
     *
     * @return void
     */
    public function testLethalStrengthWithoutRows(): void
    {
        self::assertNull($this->wounds()->lethalStrength($this->slice(), ['states' => []]));
    }

    /**
     * Без `death_check_code` немедленной проверки нет.
     *
     * @return void
     */
    public function testImmediateWithoutDeathCheckCode(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
        ]);

        $result = $this->wounds()->immediate($this->slice(), ['states' => []], $spec, 8);

        self::assertNull($result['roll']);
        self::assertFalse($result['died']);
        self::assertSame([], $result['operations']);
    }

    /**
     * Уже мёртвый не бросает и получает `dead => true`.
     *
     * @return void
     */
    public function testEndOfTurnSkipsWhenDead(): void
    {
        $result = $this->wounds()->endOfTurn($this->slice(), ['dead' => true, 'states' => []]);

        self::assertNull($result['roll']);
        self::assertTrue($result['dead']);
        self::assertFalse($result['died']);
        self::assertSame([], $result['operations']);
    }

    /**
     * Строка увечья с летальным флагом.
     *
     * @param int $strength Сила.
     *
     * @return array<string, mixed> Строка.
     */
    private function maimRow(int $strength): array
    {
        return [
            'stateRuleCode' => 'maim',
            'value' => $strength,
            'maim' => [
                'permanent' => false,
                'lethal' => true,
                'disfiguring' => false,
                'healTotal' => 1,
                'healUnit' => 'days',
            ],
        ];
    }

    /**
     * Срез с карточками `maim` и `dead`.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        $check = $this->rule('check-death', 'check', ['roll_pool' => ['dice' => '4d6']]);
        $maim = $this->rule('maim', 'state', [
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
            'death_check_code' => 'check-death',
        ]);
        $dead = $this->rule('dead', 'state', [
            'value_type' => 'flag',
            'aggregation' => 'max',
            'death' => true,
        ]);

        return new CharacterRuleSlice(1, 1, 'world', [$check, $maim, $dead], []);
    }

    /**
     * Проверки смерти без броска: порт броска не читается.
     *
     * @return GameLethalWounds Проверки.
     */
    private function wounds(): GameLethalWounds
    {
        $states = new GameStrikeConsequenceStates(
            new GameMechanicResolver(
                $this->createMock(IMechanics::class),
                $this->createMock(IMechanicEngine::class),
            ),
            new GameStateScale(),
        );
        $checks = (new ReflectionClass(GameCheckRoll::class))->newInstanceWithoutConstructor();
        $wounds = (new ReflectionClass(GameLethalWounds::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(GameLethalWounds::class, 'states'))->setValue($wounds, $states);
        (new ReflectionProperty(GameLethalWounds::class, 'checks'))->setValue($wounds, $checks);

        return $wounds;
    }

    /**
     * Карточка правила.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Spec.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, $code, '', $spec, [], [], 'ready', '', DateTime::now()),
            [],
        );
    }
}
