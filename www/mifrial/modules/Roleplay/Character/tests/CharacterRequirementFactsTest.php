<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterRequirementFacts;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Requirement\HasAbilityRequirement;
use Mifrial\Roleplay\Rule\Service\AbilityRequirementCheck;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет сборку фактов листа для требований.
 */
final class CharacterRequirementFactsTest extends TestCase
{
    /**
     * Уровни, характеристики, лимиты и признаки попадают в факты.
     *
     * @return void
     */
    public function testForModelCollectsNumbersAndTraits(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', ['cost_os' => 0, 'characteristics' => [], 'abilities' => []], ['human']),
            $this->rule('swing', 'ability', ['type' => 'trait'], ['melee', 'combat']),
            $this->rule('mastery', 'ability', ['type' => 'trait', 'domain_ref' => 'weapon-family'], ['training']),
            $this->rule('strength', 'characteristic', ['weapon_mastery' => ['profiles' => ['strike']]], []),
            $this->rule('sword', 'item', [
                'category' => 'weapon',
                'innate' => false,
                'special_rule_codes' => [],
                'proficiency_family_code' => 'sword',
                'weapon' => ['weapon_profiles' => [[
                    'type' => 'strike',
                    'distance' => [
                        'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                        'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                    ],
                    'accuracy' => ['base' => 3, 'size' => 0],
                ]]],
            ], ['blade']),
            $this->rule('mail', 'item', [
                'category' => 'armor',
                'innate' => false,
                'special_rule_codes' => [],
                'proficiency_family_code' => 'heavy',
            ], ['plate']),
        ]);
        $facts = (new CharacterRequirementFacts())->forModel(
            $slice,
            $this->choices([
                ['ruleCode' => 'swing', 'level' => 2],
                ['ruleCode' => 'mastery', 'level' => 3, 'domainCode' => 'sword'],
            ]),
            ['swing' => 2, 'mastery' => 3, 'derived' => 1],
            ['strength' => new DimensionalNumber(4, 1)],
            ['focus' => 5],
        );

        self::assertSame(['swing' => 2, 'mastery' => 3, 'derived' => 1], $facts->numbers->levels);
        self::assertSame(4, $facts->numbers->characteristics['strength']->getBase());
        self::assertSame(['focus' => 5], $facts->numbers->resourceLimits);
        self::assertSame(['melee', 'combat'], $facts->traits->abilityKeywords['swing']);
        self::assertContains('human', $facts->traits->keywords);
        self::assertContains('melee', $facts->traits->keywords);
        self::assertNotContains('blade', $facts->traits->keywords);
        self::assertSame(['blade'], $facts->traits->weaponFamiliesByKeyword['sword']);
        self::assertArrayNotHasKey('heavy', $facts->traits->weaponFamiliesByKeyword);
        self::assertSame(['sword' => 3], $facts->traits->weaponMasteryLevels);
        self::assertArrayHasKey('sword', $facts->traits->weaponMasteryValues);
        self::assertSame(
            1,
            $facts->traits->weaponMasteryValues['sword']->compare(new DimensionalNumber(4, 1)),
        );
        self::assertArrayNotHasKey('heavy', $facts->traits->weaponMasteryValues);
        self::assertNull($facts->unmodelled->speed);
        self::assertSame([], $facts->unmodelled->magicPaths);
        self::assertSame([], $facts->unmodelled->magicPathExperience);
    }

    /**
     * Домены экземпляров и покрытие путей попадают в признаки.
     *
     * @return void
     */
    public function testTraitsCarryAbilityDomainsAndPathCovers(): void
    {
        $slice = $this->slice([
            $this->rule('arcanist', 'magic_path', ['includes_path_codes' => ['psionic']]),
            $this->rule('psionic', 'magic_path', []),
            $this->rule('shaman', 'magic_path', ['includes_path_codes' => ['sorcery']]),
            $this->rule('sorcery', 'magic_path', []),
            $this->rule('discharge', 'ability', ['type' => 'trait']),
            $this->rule('bolt', 'ability', ['type' => 'trait']),
            $this->rule('drifter', 'ability', ['type' => 'trait']),
        ]);
        $facts = (new CharacterRequirementFacts())->forModel(
            $slice,
            $this->choices([
                ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'psionic'],
                ['ruleCode' => 'bolt', 'level' => 1, 'domainCode' => 'arcanist'],
                ['ruleCode' => 'drifter', 'level' => 1, 'domainCode' => 'missing-path'],
            ]),
            ['discharge' => 1, 'bolt' => 1, 'drifter' => 1],
            [],
            [],
        );

        self::assertSame(['psionic'], $facts->traits->abilityDomains['discharge']);
        self::assertSame(['arcanist'], $facts->traits->abilityDomains['bolt']);
        self::assertArrayNotHasKey('drifter', $facts->traits->abilityDomains);
        self::assertSame(['arcanist', 'psionic'], $facts->traits->pathCovers['arcanist']);
        self::assertSame(['psionic'], $facts->traits->pathCovers['psionic']);
        self::assertSame(['shaman', 'sorcery'], $facts->traits->pathCovers['shaman']);
    }

    /**
     * Уровни знаний по типам попадают в факты.
     *
     * @return void
     */
    public function testForModelCollectsKnowledgeLevels(): void
    {
        $slice = $this->slice([
            $this->rule('znanie', 'ability', ['type' => 'skill', 'multiple' => true, 'zones' => []]),
        ]);
        $facts = (new CharacterRequirementFacts())->forModel(
            $slice,
            $this->choices([
                ['ruleCode' => 'znanie', 'level' => 1, 'fieldCode' => 'physiology', 'domain' => 'Физиология · Люди'],
                ['ruleCode' => 'znanie', 'level' => 3, 'fieldCode' => 'physiology', 'domain' => 'Физиология · Эльфы'],
                ['ruleCode' => 'znanie', 'level' => 2, 'fieldCode' => 'laws', 'domain' => 'Законы · Север'],
            ]),
            ['znanie' => 3],
            [],
            [],
        );

        self::assertSame(['physiology' => 3, 'laws' => 2], $facts->knowledge->fieldLevels);
    }

    /**
     * Автоматические trait-способности расы считаются взятыми на 1 уровне.
     *
     * @return void
     */
    public function testAutomaticRaceTraitsCountAsLevelOne(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', [
                'abilities' => [
                    ['ability_code' => 'natural-horns', 'automatic' => true],
                    ['ability_code' => 'natural-claws', 'automatic' => false],
                ],
            ]),
            $this->rule('natural-horns', 'ability', ['type' => 'trait']),
            $this->rule('natural-claws', 'ability', ['type' => 'trait']),
        ]);
        $facts = (new CharacterRequirementFacts())->forModel(
            $slice,
            $this->choices([]),
            [],
            [],
            [],
        );

        self::assertSame(1, $facts->numbers->levels['natural-horns'] ?? null);
        self::assertArrayNotHasKey('natural-claws', $facts->numbers->levels);
        $check = new AbilityRequirementCheck();
        self::assertTrue($check->check(new HasAbilityRequirement('natural-horns', null), $facts));
    }

    /**
     * Скорость актора попадает в неучтённые факты.
     *
     * @return void
     */
    public function testForDocumentsCarriesSpeed(): void
    {
        $speed = ['horizontal' => ['direction' => 'front', 'stepsPerActionPoint' => 2]];
        $facts = (new CharacterRequirementFacts())->forDocuments(
            $this->slice([]),
            [],
            [],
            $speed,
        );

        self::assertSame($speed, $facts->unmodelled->speed);
        self::assertSame([], $facts->unmodelled->magicPaths);
    }

    /**
     * withLevels меняет только уровни.
     *
     * @return void
     */
    public function testWithLevelsKeepsOtherFacts(): void
    {
        $slice = $this->slice([
            $this->rule('swing', 'ability', ['type' => 'trait'], ['melee']),
        ]);
        $facts = (new CharacterRequirementFacts())->forModel(
            $slice,
            $this->choices([['ruleCode' => 'swing', 'level' => 1]]),
            ['swing' => 1],
            [],
            [],
        );
        $changed = $facts->withLevels(['swing' => 0]);

        self::assertSame(['swing' => 0], $changed->numbers->levels);
        self::assertSame(['melee'], $changed->traits->abilityKeywords['swing']);
        self::assertSame($facts->traits->keywords, $changed->traits->keywords);
    }

    /**
     * Собирает выборы.
     *
     * @param array<int, array<string, mixed>> $abilities Способности.
     *
     * @return CharacterChoices Выборы.
     */
    private function choices(array $abilities): CharacterChoices
    {
        return (new CharacterChoiceAssembler())->assemble('Hero', 'human', $abilities, [], [], [], null);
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
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec, array $keywords = []): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            $keywords,
        );
    }
}
