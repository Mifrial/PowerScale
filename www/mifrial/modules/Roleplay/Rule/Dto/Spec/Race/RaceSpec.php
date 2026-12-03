<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Spec расы: родитель, цена ОС, характеристики, способности и шаблон тела.
 */
final class RaceSpec implements RuleSpec
{
    /**
     * Создаёт spec.
     *
     * @param string|null $parentRaceCode Предок.
     * @param int $costOs Цена ОС.
     * @param array<int, RaceCharacteristic> $characteristics Характеристики.
     * @param array<int, RaceAbilityRef> $abilities Способности.
     * @param DimensionalNumber|null $movementStep Шаг расы.
     * @param string|null $bodyPlanCode Шаблон тела; null при указанном ключе отключает шаблон.
     * @param bool $bodyPlanSpecified Ключ `body_plan_code` задан явно.
     * @param array<int, BodyItemOverride> $bodyItemOverrides Отклонения от шаблона.
     * @param RaceHeight|null $height Диапазон роста или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?string $parentRaceCode,
        private readonly int $costOs,
        private readonly array $characteristics,
        private readonly array $abilities,
        private readonly ?DimensionalNumber $movementStep = null,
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
        return 'race';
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
     * Цена в очках создания.
     *
     * @return int Цена.
     */
    public function getCostOs(): int
    {
        return $this->costOs;
    }

    /**
     * Стартовые характеристики.
     *
     * @return array<int, RaceCharacteristic> Список.
     */
    public function getCharacteristics(): array
    {
        return $this->characteristics;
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
     * Шаг расы. Нет поля — 1 ипари.
     *
     * @return DimensionalNumber Шаг.
     */
    public function getMovementStep(): DimensionalNumber
    {
        return $this->movementStep ?? new DimensionalNumber(1, 0);
    }

    /**
     * Диапазон роста расы.
     *
     * @return RaceHeight|null Диапазон или null, если раса его не задаёт.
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
