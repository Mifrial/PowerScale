<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterAbilityActivity;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет эффективные уровни способностей.
 */
final class CharacterAbilityActivityTest extends TestCase
{
    /**
     * Автоматическая расовая база не теряется при повторной проверке требований.
     *
     * @return void
     */
    public function testAutomaticRaceBaseKeepsDependentTraitActive(): void
    {
        $slice = $this->slice([
            $this->rule('arghat', 'race', [
                'abilities' => [
                    ['ability_code' => 'natural-horns', 'automatic' => true],
                ],
            ]),
            $this->rule('natural-horns', 'ability', ['type' => 'trait']),
            $this->rule('groghaar-horns-power', 'ability', [
                'type' => 'trait',
                'requirements' => [
                    [
                        'level' => 1,
                        'requirements' => [
                            [
                                'type' => 'has_ability',
                                'ability_code' => 'natural-horns',
                                'min_level' => 1,
                            ],
                        ],
                    ],
                ],
            ]),
        ]);
        $choices = (new CharacterChoiceAssembler())->assemble(
            'Даконь',
            'arghat',
            [['ruleCode' => 'groghaar-horns-power', 'level' => 1, 'zone' => 'os']],
            [],
            [],
            [],
            true,
        );

        $levels = (new CharacterAbilityActivity())->effectiveLevels(
            $slice,
            $choices,
            ['groghaar-horns-power' => 1],
            [],
            [],
            [],
        );

        self::assertSame(1, $levels['groghaar-horns-power'] ?? null);
    }

    /**
     * Срез.
     *
     * @param array<int, CharacterResolvedRule> $live Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $live): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $live, []);
    }

    /**
     * Правило среза.
     *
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
