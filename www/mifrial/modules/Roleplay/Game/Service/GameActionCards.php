<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\ResourceComponent;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\SomaticComponent;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ActionEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\AfterActionUntilResourceSpentCheckModifierEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ApplyStateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ItemManaRefillEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\NextActionAttackAccuracyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\NextActionAttackCostEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\NextActionAttackDodgeSoakFromReactionEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\NextActionAttackScoreAdjustEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\NextActionCostEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\RequirePreviousAttackEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\PostureOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\TurnOperation;

/**
 * Поиск и проверка не-атакующих карточек действия.
 */
final class GameActionCards
{
    /**
     * Код единственной карточки с нужной боевой семантикой.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param string $combatAction Семантика, например wait.
     *
     * @return string Код карточки.
     *
     * @throws GameInvalidException Если карточки нет или их несколько.
     */
    public function getByCombatAction(CharacterRuleSlice $slice, string $combatAction): string
    {
        $codes = [];
        foreach ($slice->getLiveRules() as $rule) {
            if ($rule->isSpecBroken()) {
                continue;
            }

            $spec = $rule->getSpec();
            if ($spec instanceof AbilityActionSpec && $spec->getBase()->getCombatAction() === $combatAction) {
                $codes[] = $rule->getCode();
            }
        }

        if (count($codes) !== 1) {
            throw new GameInvalidException('Game action is missing or ambiguous');
        }

        return $codes[0];
    }

    /**
     * Проверяет, что карточка существует и не является ударом.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param string $actionRuleCode Карточка.
     *
     * @return AbilityActionSpec Спецификация действия.
     *
     * @throws GameInvalidException Если карточка битая или является ударом.
     */
    public function assertNonAttackAction(CharacterRuleSlice $slice, string $actionRuleCode): AbilityActionSpec
    {
        $rule = $slice->findLive($actionRuleCode);
        $spec = $rule?->getSpec();
        if ($rule === null || $rule->isSpecBroken() || !$spec instanceof AbilityActionSpec) {
            throw new GameInvalidException('Game action card is invalid');
        }

        if ($spec->getBase()->getAttackMode() !== null) {
            throw new GameInvalidException('Game action card is not an action');
        }

        return $spec;
    }

    /**
     * Проверяет, что общий серверный сценарий умеет применить карточку.
     *
     * Поддержка определяется составом спецификации, а не кодом карточки:
     * только ресурсные компоненты, операция posture и известные эффекты.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param string $actionRuleCode Карточка.
     *
     * @return AbilityActionSpec Спецификация.
     *
     * @throws GameInvalidException Если карточка не-атакующая, но серверу не по силам.
     */
    public function assertServerPerformable(CharacterRuleSlice $slice, string $actionRuleCode): AbilityActionSpec
    {
        $spec = $this->assertNonAttackAction($slice, $actionRuleCode);
        $this->assertComponents($spec->getComponents());
        $this->assertOperations($spec->getOperations());
        $this->assertEffects($spec->getBase()->getActionEffects());

        return $spec;
    }

    /**
     * Нужен ли карточке предыдущий удар.
     *
     * @param AbilityActionSpec $spec Спецификация.
     *
     * @return bool true, если есть require_previous_attack.
     */
    public function hasRequirePreviousAttack(AbilityActionSpec $spec): bool
    {
        foreach ($spec->getBase()->getActionEffects() as $effect) {
            if ($effect instanceof RequirePreviousAttackEffect) {
                return true;
            }
        }

        return false;
    }

    /**
     * Все компоненты карточки ресурсные или соматические.
     *
     * @param array<int, mixed> $components Компоненты.
     *
     * @return void
     *
     * @throws GameInvalidException Если компонент не поддержан сервером.
     */
    private function assertComponents(array $components): void
    {
        foreach ($components as $component) {
            if ($component instanceof ResourceComponent || $component instanceof SomaticComponent) {
                continue;
            }

            throw new GameInvalidException('Game action component is not supported on the server');
        }
    }

    /**
     * Операции карточки — posture, движение или поворот без вертикали.
     *
     * @param array<int, mixed> $operations Операции.
     *
     * @return void
     *
     * @throws GameInvalidException Если операция не поддержана сервером.
     */
    private function assertOperations(array $operations): void
    {
        foreach ($operations as $operation) {
            if ($operation instanceof PostureOperation || $operation instanceof TurnOperation) {
                continue;
            }

            if ($operation instanceof MovementOperation) {
                if ($operation->getVertical() !== [] || $operation->findVerticalDistance() !== null) {
                    throw new GameInvalidException('Game action vertical movement is not supported');
                }

                continue;
            }

            throw new GameInvalidException('Game action operation is not supported on the server');
        }
    }

    /**
     * Все эффекты карточки поддержаны сервером.
     *
     * @param array<int, mixed> $effects Эффекты.
     *
     * @return void
     *
     * @throws GameInvalidException Если эффект не поддержан сервером.
     */
    private function assertEffects(array $effects): void
    {
        foreach ($effects as $effect) {
            if (!$this->isServerEffect($effect)) {
                throw new GameInvalidException('Game action effect is not supported on the server');
            }
        }
    }

    /**
     * Эффект умеет применять общий серверный сценарий.
     *
     * @param ActionEffect $effect Эффект.
     *
     * @return bool true, если эффект поддерживается.
     */
    private function isServerEffect(ActionEffect $effect): bool
    {
        return $effect instanceof RequirePreviousAttackEffect
            || $effect instanceof ApplyStateEffect
            || $effect instanceof ItemManaRefillEffect
            || $effect instanceof NextActionAttackAccuracyEffect
            || $effect instanceof NextActionAttackScoreAdjustEffect
            || $effect instanceof NextActionAttackDodgeSoakFromReactionEffect
            || $effect instanceof AfterActionUntilResourceSpentCheckModifierEffect
            || $effect instanceof NextActionCostEffect
            || $effect instanceof NextActionAttackCostEffect;
    }
}
