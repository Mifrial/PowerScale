<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\StateModifierSource;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StateModifyGrant;

/**
 * Пассивные `state_modify` выбранных и расовых способностей.
 */
final class CharacterStateModifierGrants
{
    /**
     * Создаёт сборщик.
     *
     * @param CharacterDonorGrants $donorGrants Гранты донора.
     * @param CharacterRaceAbilityCodes $raceCodes Коды расы.
     * @param CharacterGrantParameters $parameters Параметры формул.
     *
     * @return void
     */
    public function __construct(
        private readonly CharacterDonorGrants $donorGrants,
        private readonly CharacterRaceAbilityCodes $raceCodes,
        private readonly CharacterGrantParameters $parameters,
    ) {
    }

    /**
     * Гранты `state_modify` в детерминированном порядке.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param array<string, int> $levels Уровни.
     *
     * @return array<int, StateModifierSource> Источники.
     */
    public function collect(CharacterRuleSlice $slice, CharacterChoices $choices, array $levels): array
    {
        $reader = new CharacterAbilityGrantReader($this->donorGrants, $this->raceCodes);
        $rows = [];
        foreach ($reader->grants($slice, $choices, $levels) as $donor) {
            $grant = $donor->getGrant();
            if (!$grant instanceof StateModifyGrant) {
                continue;
            }

            $rows[] = new StateModifierSource(
                $grant->getModify(),
                $donor->getDonorCode(),
                max(1, $donor->getBlockLevel()),
                $this->parameters->forGrant($slice, $choices, $donor),
            );
        }

        usort(
            $rows,
            static fn (StateModifierSource $left, StateModifierSource $right): int =>
                [$left->getSourceCode(), $left->getUnits()] <=> [$right->getSourceCode(), $right->getUnits()],
        );

        return $rows;
    }
}
