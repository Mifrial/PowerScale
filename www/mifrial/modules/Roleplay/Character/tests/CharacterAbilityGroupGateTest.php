<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterAbilityGroupGate;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Серверный лимит групп способностей.
 */
final class CharacterAbilityGroupGateTest extends TestCase
{
    /**
     * Две способности при selectLimit 1 — отказ на второй.
     *
     * @return void
     */
    public function testRejectsTwoMembersOfLimitOne(): void
    {
        $problems = $this->gate($this->slice([
            $this->group('horns', 1),
            $this->traitRule('horn-power', 'horns'),
            $this->traitRule('horn-advantage', 'horns'),
        ]), ['horn-power', 'horn-advantage']);

        self::assertCount(1, $problems);
        self::assertSame('CHARACTER_ABILITY_GROUP', $problems[0]->getCode());
        self::assertSame('abilities.1', $problems[0]->getPath());
    }

    /**
     * Два члена при selectLimit 2 допустимы.
     *
     * @return void
     */
    public function testAllowsMembersWithinLimit(): void
    {
        $problems = $this->gate($this->slice([
            $this->group('skills', 2),
            $this->traitRule('first', 'skills'),
            $this->traitRule('second', 'skills'),
        ]), ['first', 'second']);

        self::assertSame([], $problems);
    }

    /**
     * Группа без лимита не ограничивает.
     *
     * @return void
     */
    public function testUnlimitedGroupAllowsMembers(): void
    {
        $problems = $this->gate($this->slice([
            $this->group('skills', -1),
            $this->traitRule('first', 'skills'),
            $this->traitRule('second', 'skills'),
        ]), ['first', 'second']);

        self::assertSame([], $problems);
    }

    /**
     * Способности без group_code не считаются.
     *
     * @return void
     */
    public function testIgnoresAbilitiesWithoutGroup(): void
    {
        $problems = $this->gate($this->slice([
            $this->traitRule('first'),
            $this->traitRule('second'),
        ]), ['first', 'second']);

        self::assertSame([], $problems);
    }

    /**
     * Прогон проверки.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<int, string> $codes Коды способностей.
     *
     * @return array<int, \Mifrial\Roleplay\Character\Dto\CharacterProblem> Отказы.
     */
    private function gate(CharacterRuleSlice $slice, array $codes): array
    {
        $abilities = [];
        foreach ($codes as $index => $code) {
            $abilities[] = ['ruleCode' => $code, 'level' => 1, 'domainCode' => 'world-' . $index];
        }

        $choices = (new CharacterChoiceAssembler())->assemble('Hero', 'human', $abilities, [], [], [], null);

        return (new CharacterAbilityGroupGate())->problems($slice, $choices);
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
     * Группирующее правило.
     *
     * @param string $code Код.
     * @param int $limit Лимит.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function group(string $code, int $limit): CharacterResolvedRule
    {
        return $this->rule($code, ['type' => 'group', 'selectLimit' => $limit]);
    }

    /**
     * Черта-член группы.
     *
     * @param string $code Код.
     * @param string|null $group Группа.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function traitRule(string $code, ?string $group = null): CharacterResolvedRule
    {
        return $this->rule($code, [
            'type' => 'trait',
            'zones' => [],
            'requirements' => [],
            'grants' => [],
            'parent_ability_code' => null,
            ...($group === null ? [] : ['group_code' => $group]),
        ]);
    }

    /**
     * Правило среза.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Документ.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'ability', 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
