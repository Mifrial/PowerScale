<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChain;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeResourceSpend;

/**
 * Применённое улучшение каста.
 */
final class GameSpellCastAppliedUpgrade
{
    /**
     * Собирает запись.
     *
     * @param string $ruleCode Код способности.
     * @param string $name Подпись способности.
     * @param int $value Выбранное значение шага.
     * @param int $actionPointDelta Добавка ОД.
     * @param int $checkAdvantage Преимущество сотворения.
     * @param int $resistancePenetration Пробитие сопротивления.
     * @param int $requiredPowerDelta Добавка Требуемой мощи.
     * @param SpellChain|null $chain Цепь прыжков или null.
     * @param int $requiredControlDelta Добавка Требуемого контроля.
     * @param bool $range Дальность вместо касания.
     * @param bool $statePermanence Состояние остаётся после срока.
     * @param SpellUpgradeResourceSpend|null $resourceSpend Заём ресурса или null.
     * @param string|null $sourceKey Строка-источник заёма.
     *
     * @return void
     */
    public function __construct(
        private readonly string $ruleCode,
        private readonly string $name,
        private readonly int $value,
        private readonly int $actionPointDelta,
        private readonly int $checkAdvantage,
        private readonly int $resistancePenetration,
        private readonly int $requiredPowerDelta,
        private readonly ?SpellChain $chain = null,
        private readonly int $requiredControlDelta = 0,
        private readonly bool $range = false,
        private readonly bool $statePermanence = false,
        private readonly ?SpellUpgradeResourceSpend $resourceSpend = null,
        private readonly ?string $sourceKey = null,
    ) {
    }

    /**
     * Код способности.
     *
     * @return string Код.
     */
    public function getRuleCode(): string
    {
        return $this->ruleCode;
    }

    /**
     * Подпись.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Выбранное значение.
     *
     * @return int Значение.
     */
    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Добавка ОД.
     *
     * @return int Число.
     */
    public function getActionPointDelta(): int
    {
        return $this->actionPointDelta;
    }

    /**
     * Преимущество сотворения.
     *
     * @return int Число.
     */
    public function getCheckAdvantage(): int
    {
        return $this->checkAdvantage;
    }

    /**
     * Пробитие сопротивления.
     *
     * @return int Число.
     */
    public function getResistancePenetration(): int
    {
        return $this->resistancePenetration;
    }

    /**
     * Добавка Требуемой мощи.
     *
     * @return int Число.
     */
    public function getRequiredPowerDelta(): int
    {
        return $this->requiredPowerDelta;
    }

    /**
     * Цепь прыжков.
     *
     * @return SpellChain|null Цепь или null.
     */
    public function getChain(): ?SpellChain
    {
        return $this->chain;
    }

    /**
     * Добавка Требуемого контроля.
     *
     * @return int Число.
     */
    public function getRequiredControlDelta(): int
    {
        return $this->requiredControlDelta;
    }

    /**
     * Дальность вместо касания.
     *
     * @return bool true, если каст идёт на расстоянии.
     */
    public function isRange(): bool
    {
        return $this->range;
    }

    /**
     * Состояние остаётся после срока.
     *
     * @return bool true, если состояние постоянное.
     */
    public function isStatePermanence(): bool
    {
        return $this->statePermanence;
    }

    /**
     * Заём ресурса.
     *
     * @return SpellUpgradeResourceSpend|null Форма или null.
     */
    public function getResourceSpend(): ?SpellUpgradeResourceSpend
    {
        return $this->resourceSpend;
    }

    /**
     * Строка-источник заёма.
     *
     * @return string|null Ключ или null.
     */
    public function getSourceKey(): ?string
    {
        return $this->sourceKey;
    }

    /**
     * Пункты используемой мощи от заёма.
     *
     * @return int Число.
     */
    public function getUsedPowerDelta(): int
    {
        if ($this->resourceSpend === null) {
            return 0;
        }

        return $this->value * $this->resourceSpend->getPowerPerSpend();
    }

    /**
     * Пункты доступного контроля от заёма.
     *
     * @return int Число.
     */
    public function getAvailableControlDelta(): int
    {
        if ($this->resourceSpend === null) {
            return 0;
        }

        return $this->value * $this->resourceSpend->getControlPerSpend();
    }
}
