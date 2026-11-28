<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Game\Service\GameSpellDeviation;
use Mifrial\Roleplay\Game\Service\GameSpellSourceBonus;
use Mifrial\Roleplay\Game\Service\GameSpellSourcePower;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\MagicPath\MagicPathSpec;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Потолок мощи источника: ядро даёт мощь, предмет-носитель записи — нет.
 */
final class GameSpellSourcePowerTest extends TestCase
{
    /**
     * Доспех-носитель записи источником не становится, ядро берёт параметр экземпляра.
     *
     * @return void
     */
    public function testRecordCarrierHasNoPowerButCoreDoes(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('wood-armor-item', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'special_rule_codes' => [],
            ]),
            $this->rule('magic-core', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'special_rule_codes' => [],
                'grants' => [[
                    'type' => 'characteristic_parameter',
                    'characteristic_code' => 'magic-power',
                    'parameter_code' => 'power',
                    'per_unit' => 1,
                    'permanent' => true,
                ]],
            ]),
        ], []);
        $path = new MagicPathSpec(
            'check-spell-cast',
            'check-spell-cast',
            'magic-power',
            null,
            null,
            [],
            false,
            true,
        );
        $choices = ['inventory' => [
            ['id' => 4, 'ruleCode' => 'wood-armor-item', 'equipped' => true],
            ['id' => 5, 'ruleCode' => 'magic-core', 'equipped' => true, 'parameters' => [
                'power' => ['base' => 4, 'size' => 0],
            ]],
        ]];
        $model = (new CharacterChoiceAssembler())->assemble('', '', [], $choices['inventory'], [], [], null);
        $service = new GameSpellSourcePower(
            new GameSpellDeviation($this->createMock(IMechanics::class)),
            new GameSpellSourceBonus(new FormulaEvaluations()),
        );
        $sheet = ['characteristics' => [[
            'characteristicCode' => 'magic-power',
            'value' => ['base' => 4, 'size' => 0],
        ]]];

        $core = $service->resolve($slice, $path, ['kind' => 'item', 'inventoryId' => 5], $choices, $sheet, $model);
        self::assertNotNull($core);
        self::assertSame(4, $core->getBase());
        self::assertSame(0, $core->getSize());

        self::assertNull(
            $service->resolve($slice, $path, ['kind' => 'item', 'inventoryId' => 4], $choices, $sheet, $model),
        );
    }

    /**
     * Старое ядро без параметра берёт мощь из характеристики пути.
     *
     * @return void
     */
    public function testCoreWithoutParameterUsesPathCharacteristic(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('magic-core', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'special_rule_codes' => [],
            ]),
        ], []);
        $path = new MagicPathSpec(
            'check-spell-cast',
            'check-spell-cast',
            'magic-power',
            null,
            null,
            [],
            false,
            true,
        );
        $choices = ['inventory' => [['id' => 5, 'ruleCode' => 'magic-core', 'equipped' => true]]];
        $model = (new CharacterChoiceAssembler())->assemble('', '', [], $choices['inventory'], [], [], null);
        $service = new GameSpellSourcePower(
            new GameSpellDeviation($this->createMock(IMechanics::class)),
            new GameSpellSourceBonus(new FormulaEvaluations()),
        );
        $sheet = ['characteristics' => [[
            'characteristicCode' => 'magic-power',
            'value' => ['base' => 3, 'size' => 1],
        ]]];

        $core = $service->resolve($slice, $path, ['kind' => 'item', 'inventoryId' => 5], $choices, $sheet, $model);

        self::assertNotNull($core);
        self::assertSame(3, $core->getBase());
        self::assertSame(1, $core->getSize());
    }

    /**
     * Живое правило.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Спека.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, $code, '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
