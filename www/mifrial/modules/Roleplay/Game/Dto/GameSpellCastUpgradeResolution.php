<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Mechanic\Dto\RollAdvantage;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChain;

/**
 * Разрешённые улучшения каста и их суммарный эффект.
 */
final class GameSpellCastUpgradeResolution
{
    /**
     * Собирает результат.
     *
     * @param array<int, GameSpellCastAppliedUpgrade> $applied Применённые улучшения.
     * @param array<int, RollAdvantage> $advantages Преимущества сотворения.
     * @param GameSpellCastInstrument|null $instrument Выбранный инструмент.
     *
     * @return void
     */
    public function __construct(
        private readonly array $applied,
        private readonly array $advantages,
        private readonly ?GameSpellCastInstrument $instrument = null,
    ) {
    }

    /**
     * Выбранный инструмент.
     *
     * @return GameSpellCastInstrument|null Инструмент или null.
     */
    public function getInstrument(): ?GameSpellCastInstrument
    {
        return $this->instrument;
    }

    /**
     * Применённые улучшения.
     *
     * @return array<int, GameSpellCastAppliedUpgrade> Список.
     */
    public function getApplied(): array
    {
        return $this->applied;
    }

    /**
     * Суммарная добавка ОД.
     *
     * @return int Число.
     */
    public function getActionPointDelta(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getActionPointDelta();
        }

        foreach ($this->instrumentEffects() as $effect) {
            if ($effect->getType() === 'action_points') {
                $total += $effect->getValue();
            }
        }

        return $total;
    }

    /**
     * Суммарная добавка Требуемой мощи.
     *
     * @return int Число.
     */
    public function getRequiredPowerDelta(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getRequiredPowerDelta();
        }

        return $total;
    }

    /**
     * Суммарная добавка Требуемого контроля.
     *
     * @return int Число.
     */
    public function getRequiredControlDelta(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getRequiredControlDelta();
        }

        return $total;
    }

    /**
     * Суммарный сдвиг используемой мощи от заёма.
     *
     * @return int Пункты.
     */
    public function getUsedPowerDelta(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getUsedPowerDelta();
        }

        return $total;
    }

    /**
     * Суммарный сдвиг доступного контроля от заёма.
     *
     * @return int Пункты.
     */
    public function getAvailableControlDelta(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getAvailableControlDelta();
        }

        return $total;
    }

    /**
     * Улучшения с заёмом ресурса.
     *
     * @return array<int, GameSpellCastAppliedUpgrade> Список.
     */
    public function getResourceSpends(): array
    {
        return array_values(array_filter(
            $this->applied,
            fn (GameSpellCastAppliedUpgrade $upgrade): bool => $upgrade->getResourceSpend() !== null,
        ));
    }

    /**
     * Есть улучшение, заменяющее касание дальностью.
     *
     * @return bool true, если каст идёт на расстоянии.
     */
    public function isRange(): bool
    {
        foreach ($this->applied as $upgrade) {
            if ($upgrade->isRange()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Предел дальности выбранного улучшения: максимальное N среди дальних.
     *
     * @return int|null Ипари или null, если дальности нет.
     */
    public function getRangeLimit(): ?int
    {
        $limit = null;
        foreach ($this->applied as $upgrade) {
            if (!$upgrade->isRange()) {
                continue;
            }

            $limit = $limit === null ? $upgrade->getValue() : max($limit, $upgrade->getValue());
        }

        return $limit;
    }

    /**
     * Есть улучшение, оставляющее состояние навсегда.
     *
     * @return bool true, если состояние постоянное.
     */
    public function hasStatePermanence(): bool
    {
        foreach ($this->applied as $upgrade) {
            if ($upgrade->isStatePermanence()) {
                return true;
            }
        }

        foreach ($this->instrumentEffects() as $effect) {
            if ($effect->getType() === 'state_permanence') {
                return true;
            }
        }

        return false;
    }

    /**
     * Суммарное пробитие сопротивления.
     *
     * @return int Число.
     */
    public function getResistancePenetration(): int
    {
        $total = 0;
        foreach ($this->applied as $upgrade) {
            $total += $upgrade->getResistancePenetration();
        }

        foreach ($this->instrumentEffects() as $effect) {
            if ($effect->getType() === 'resistance_penetration') {
                $total += $effect->getValue();
            }
        }

        return $total;
    }

    /**
     * Преимущества сотворения.
     *
     * @return array<int, RollAdvantage> Список.
     */
    public function getAdvantages(): array
    {
        return $this->advantages;
    }

    /**
     * Улучшений нет.
     *
     * @return bool true, если список пуст.
     */
    public function isEmpty(): bool
    {
        return $this->applied === [] && $this->instrument === null;
    }

    /**
     * Эффекты выбранного инструмента.
     *
     * @return array<int, SpellCastEffect> Список.
     */
    private function instrumentEffects(): array
    {
        return $this->instrument === null ? [] : $this->instrument->getEffects();
    }

    /**
     * Цепь прыжков из выбранных улучшений.
     *
     * @return SpellChain|null Цепь или null, если цепь не выбрана.
     */
    public function getChain(): ?SpellChain
    {
        foreach ($this->applied as $upgrade) {
            if ($upgrade->getChain() instanceof SpellChain) {
                return $upgrade->getChain();
            }
        }

        return null;
    }

    /**
     * Код улучшения цепи из выбранных.
     *
     * @return string|null Код или null, если цепь не выбрана.
     */
    public function getChainRuleCode(): ?string
    {
        foreach ($this->applied as $upgrade) {
            if ($upgrade->getChain() instanceof SpellChain) {
                return $upgrade->getRuleCode();
            }
        }

        return null;
    }
}
