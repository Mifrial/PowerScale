<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Поля spec состояния, не порты DI.

namespace Mifrial\Roleplay\Rule\Dto\Spec;

/**
 * Spec состояния.
 */
final class StateSpec implements RuleSpec
{
    /**
     * Создаёт значение.
     *
     * @param ?string $iconCode Иконка.
     * @param string $valueType Тип значения.
     * @param string $aggregation Агрегация.
     * @param array $actionCodes Коды действий.
     * @param ?string $checkCode Проверка, которую вызывает продюсер.
     * @param ?string $increaseCheckCode Проверка прироста состояния.
     * @param bool $damageRemainder Остаток повреждений.
     * @param bool $damageExhaustion Истощение от повреждений.
     * @param bool $bloodLoss Кровопотеря.
     * @param bool $declineWeakness Упадок, слабость.
     * @param bool $declineDisabled Упадок, бессилие.
     * @param bool $declineUnconscious Упадок, бессознательность.
     * @param bool $maim Увечье.
     * @param bool $burning Горение.
     * @param bool $poisoning Отравление.
     * @param bool $lying Лежачее положение.
     * @param bool $unstable Неустойчивость.
     * @param bool $magicDeviation Отклонение магии.
     * @param array $suppressedStateCodes Коды подавляемых состояний.
     * @param array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect> $effects Эффекты.
     * @param int|null $valueMin Нижняя граница числа.
     * @param int|null $valueMax Верхняя граница числа.
     * @param array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter> $parameters Схема параметров экземпляра.
     * @param array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect> $ticks Тики.
     * @param int|null $checkDifficultySize Размер сложности проверки из `check_code`.
     * @param MaimThresholds $maimThresholds Пороги последствий увечья.
     * @param array<string, array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect>> $effectsByCode
     *        Каталог эффектов по кодам выбора.
     * @param array<string, array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect>> $ticksByCode
     *        Каталог тиков по кодам выбора.
     * @param bool $death Маркер «мёртв».
     * @param ?string $deathCheckCode Проверка смерти строки увечья; null — проверок нет.
     * @param bool $sensesDisabled Выключает все чувства.
     *
     * @return void
     */
    public function __construct(
        private readonly ?string $iconCode,
        private readonly string $valueType,
        private readonly string $aggregation,
        private readonly array $actionCodes,
        private readonly ?string $checkCode,
        private readonly ?string $increaseCheckCode,
        private readonly bool $damageRemainder,
        private readonly bool $damageExhaustion,
        private readonly bool $bloodLoss,
        private readonly bool $declineWeakness,
        private readonly bool $declineDisabled,
        private readonly bool $declineUnconscious,
        private readonly bool $maim,
        private readonly bool $burning,
        private readonly bool $poisoning,
        private readonly bool $lying,
        private readonly bool $unstable,
        private readonly bool $magicDeviation,
        private readonly array $suppressedStateCodes,
        private readonly array $effects,
        private readonly ?int $valueMin = null,
        private readonly ?int $valueMax = null,
        private readonly array $parameters = [],
        private readonly array $ticks = [],
        private readonly ?int $checkDifficultySize = null,
        private readonly ?MaimThresholds $maimThresholds = null,
        private readonly array $effectsByCode = [],
        private readonly array $ticksByCode = [],
        private readonly bool $death = false,
        private readonly ?string $deathCheckCode = null,
        private readonly bool $sensesDisabled = false,
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'state';
    }

    /**
     * Иконка.
     *
     * @return ?string Значение.
     */
    public function getIconCode(): ?string
    {
        return $this->iconCode;
    }

    /**
     * Тип значения.
     *
     * @return string Значение.
     */
    public function getValueType(): string
    {
        return $this->valueType;
    }

    /**
     * Агрегация.
     *
     * @return string Значение.
     */
    public function getAggregation(): string
    {
        return $this->aggregation;
    }

    /**
     * Коды действий.
     *
     * @return array Значение.
     */
    public function getActionCodes(): array
    {
        return $this->actionCodes;
    }

    /**
     * Проверка.
     *
     * @return ?string Значение.
     */
    public function getCheckCode(): ?string
    {
        return $this->checkCode;
    }

    /**
     * Проверка при получении или увеличении состояния.
     *
     * Сложность берётся из значения этого состояния после прироста, исход
     * задаётся карточкой проверки.
     *
     * @return ?string Значение.
     */
    public function getIncreaseCheckCode(): ?string
    {
        return $this->increaseCheckCode;
    }

    /**
     * Остаток повреждений.
     *
     * @return bool Значение.
     */
    public function isDamageRemainder(): bool
    {
        return $this->damageRemainder;
    }

    /**
     * Истощение от повреждений.
     *
     * @return bool Значение.
     */
    public function isDamageExhaustion(): bool
    {
        return $this->damageExhaustion;
    }

    /**
     * Кровопотеря.
     *
     * @return bool Значение.
     */
    public function isBloodLoss(): bool
    {
        return $this->bloodLoss;
    }

    /**
     * Упадок, слабость.
     *
     * @return bool Значение.
     */
    public function isDeclineWeakness(): bool
    {
        return $this->declineWeakness;
    }

    /**
     * Упадок, бессилие.
     *
     * @return bool Значение.
     */
    public function isDeclineDisabled(): bool
    {
        return $this->declineDisabled;
    }

    /**
     * Упадок, бессознательность.
     *
     * @return bool Значение.
     */
    public function isDeclineUnconscious(): bool
    {
        return $this->declineUnconscious;
    }

    /**
     * Увечье.
     *
     * @return bool Значение.
     */
    public function isMaim(): bool
    {
        return $this->maim;
    }

    /**
     * Горение.
     *
     * @return bool Значение.
     */
    public function isBurning(): bool
    {
        return $this->burning;
    }

    /**
     * Отравление.
     *
     * @return bool Значение.
     */
    public function isPoisoning(): bool
    {
        return $this->poisoning;
    }

    /**
     * Лежачее положение.
     *
     * @return bool Значение.
     */
    public function isLying(): bool
    {
        return $this->lying;
    }

    /**
     * Неустойчивость.
     *
     * @return bool Значение.
     */
    public function isUnstable(): bool
    {
        return $this->unstable;
    }

    /**
     * Отклонение магии.
     *
     * @return bool Значение.
     */
    public function isMagicDeviation(): bool
    {
        return $this->magicDeviation;
    }

    /**
     * Коды состояний, которые это состояние снимает и не даёт получить.
     *
     * @return array Список кодов.
     */
    public function getSuppressedStateCodes(): array
    {
        return $this->suppressedStateCodes;
    }

    /**
     * Эффекты.
     *
     * @return array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect> Список.
     */
    public function getEffects(): array
    {
        return $this->effects;
    }

    /**
     * Каталог эффектов по кодам выбора. Пустой — каталога нет.
     *
     * @return array<string, array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect>> Карта.
     */
    public function getEffectsByCode(): array
    {
        return $this->effectsByCode;
    }

    /**
     * Каталог тиков по кодам выбора. Пустой — каталога нет.
     *
     * @return array<string, array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect>> Карта.
     */
    public function getTicksByCode(): array
    {
        return $this->ticksByCode;
    }

    /**
     * Нижняя граница числа.
     *
     * @return int|null Значение.
     */
    public function getValueMin(): ?int
    {
        return $this->valueMin;
    }

    /**
     * Верхняя граница числа.
     *
     * @return int|null Значение.
     */
    public function getValueMax(): ?int
    {
        return $this->valueMax;
    }

    /**
     * Схема параметров экземпляра.
     *
     * @return array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter> Список.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Тики состояния.
     *
     * @return array<int, \Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect> Список.
     */
    public function getTicks(): array
    {
        return $this->ticks;
    }

    /**
     * Размер сложности проверки, которую вызывает `check_code`.
     *
     * @return int|null Значение или null.
     */
    public function getCheckDifficultySize(): ?int
    {
        return $this->checkDifficultySize;
    }

    /**
     * Пороги последствий увечья.
     *
     * @return MaimThresholds Пороги; нет поля — умолчания движка.
     */
    public function getMaimThresholds(): MaimThresholds
    {
        return $this->maimThresholds ?? MaimThresholds::defaults();
    }

    /**
     * Маркер «мёртв».
     *
     * @return bool Значение.
     */
    public function isDeath(): bool
    {
        return $this->death;
    }

    /**
     * Проверка смерти строки увечья.
     *
     * `null` — проверок нет (ревизии до 131).
     *
     * @return ?string Код проверки или null.
     */
    public function getDeathCheckCode(): ?string
    {
        return $this->deathCheckCode;
    }

    /**
     * Выключает ли состояние все чувства.
     *
     * @return bool Значение.
     */
    public function isSensesDisabled(): bool
    {
        return $this->sensesDisabled;
    }
}
