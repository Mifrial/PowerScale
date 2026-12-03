<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterProblem;
use Mifrial\Roleplay\Character\Dto\CharacterProblemList;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityGroupSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;

/**
 * Серверная кардинальность групп способностей: не больше selectLimit.
 *
 * TS-редактор уже снимает или отклоняет лишний выбор; сборка персонажа
 * проверяет то же правило, чтобы клиент не мог сохранить обход.
 */
final class CharacterAbilityGroupGate
{
    /**
     * Отказы за превышение лимита группы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param CharacterChoices $choices Выборы.
     *
     * @return array<int, CharacterProblem> Отказы.
     */
    public function problems(CharacterRuleSlice $slice, CharacterChoices $choices): array
    {
        $members = [];
        foreach ($choices->getAbilities() as $index => $ability) {
            $group = $this->groupOf($slice, $ability);
            if ($group === null) {
                continue;
            }

            $members[$group][] = $index;
        }

        $problems = new CharacterProblemList();
        foreach ($members as $group => $indexes) {
            $limit = $this->limitOf($slice, $group);
            if ($limit <= 0 || count($indexes) <= $limit) {
                continue;
            }

            $ordered = $indexes;
            sort($ordered);
            foreach (array_slice($ordered, $limit) as $index) {
                $problems->add(
                    'CHARACTER_ABILITY_GROUP',
                    'Ability group limit is exceeded',
                    'requirement',
                    'abilities.' . $index,
                );
            }
        }

        return $problems->all();
    }

    /**
     * Код группы выбранной способности.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterAbilityChoice $ability Выбор.
     *
     * @return string|null Код группы или null.
     */
    private function groupOf(CharacterRuleSlice $slice, CharacterAbilityChoice $ability): ?string
    {
        if ($ability->getLevel() < 1) {
            return null;
        }

        $spec = $slice->findLive($ability->getRuleCode())?->getSpec();
        if (!$spec instanceof AbilityWithBase) {
            return null;
        }

        $group = $spec->getBase()->getGroupCode();

        return $group === null || $group === '' ? null : $group;
    }

    /**
     * Лимит группы; 0 или отрицательный — без ограничения.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $group Код группы.
     *
     * @return int Лимит.
     */
    private function limitOf(CharacterRuleSlice $slice, string $group): int
    {
        $spec = $slice->findLive($group)?->getSpec();

        return $spec instanceof AbilityGroupSpec ? $spec->getSelectLimit() : 0;
    }
}
