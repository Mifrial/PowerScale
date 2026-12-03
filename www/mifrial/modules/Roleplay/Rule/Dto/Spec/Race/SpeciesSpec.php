<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpec;

/**
 * Spec вида: предок, способности, шаблон тела и таблица лет.
 */
final class SpeciesSpec implements RuleSpec
{
    /**
     * Создаёт spec.
     *
     * @param string|null $parentRaceCode Предок.
     * @param array<int, RaceAbilityRef> $abilities Способности.
     * @param array<int, AgeRange> $ageYears Таблица лет.
     * @param string|null $bodyPlanCode Шаблон тела; null при указанном ключе отключает шаблон.
     * @param bool $bodyPlanSpecified Ключ `body_plan_code` задан явно.
     * @param array<int, BodyItemOverride> $bodyItemOverrides Отклонения от шаблона.
     * @param RaceHeight|null $height Диапазон роста или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?string $parentRaceCode,
        private readonly array $abilities,
        private readonly array $ageYears,
        private readonly ?string $bodyPlanCode = null,
        private readonly bool $bodyPlanSpecified = false,
        private readonly array $bodyItemOverrides = [],
        private readonly ?RaceHeight $height = null,
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'species';
    }

    /**
     * Код предка.
     *
     * @return string|null Код или null.
     */
    public function getParentRaceCode(): ?string
    {
        return $this->parentRaceCode;
    }

    /**
     * Ссылки на способности.
     *
     * @return array<int, RaceAbilityRef> Список.
     */
    public function getAbilities(): array
    {
        return $this->abilities;
    }

    /**
     * Таблица лет.
     *
     * @return array<int, AgeRange> Диапазоны.
     */
    public function getAgeYears(): array
    {
        return $this->ageYears;
    }

    /**
     * Диапазон роста вида.
     *
     * @return RaceHeight|null Диапазон или null, если вид его не задаёт.
     */
    public function getHeight(): ?RaceHeight
    {
        return $this->height;
    }

    /**
     * Шаблон тела. null при `bodyPlanSpecified` отключает шаблон.
     *
     * @return string|null Код или null.
     */
    public function getBodyPlanCode(): ?string
    {
        return $this->bodyPlanCode;
    }

    /**
     * Ключ `body_plan_code` задан явно.
     *
     * @return bool true, если задан.
     */
    public function isBodyPlanSpecified(): bool
    {
        return $this->bodyPlanSpecified;
    }

    /**
     * Отклонения от шаблона.
     *
     * @return array<int, BodyItemOverride> Список.
     */
    public function getBodyItemOverrides(): array
    {
        return $this->bodyItemOverrides;
    }
}
