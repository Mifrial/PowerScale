<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpec;

/**
 * Шаблон тела: части, которые получает любой гуманоид.
 */
final class BodyPlanSpec implements RuleSpec
{
    /**
     * Создаёт шаблон.
     *
     * @param array<int, BodyPlanItem> $items Части тела.
     * @param BodyBaseSpec|null $base База тела или null — гуманоидная.
     *
     * @return void
     */
    public function __construct(
        private readonly array $items,
        private readonly ?BodyBaseSpec $base = null,
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'body_plan';
    }

    /**
     * Части тела.
     *
     * @return array<int, BodyPlanItem> Список.
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * База тела.
     *
     * @return BodyBaseSpec База; null означает гуманоидную.
     */
    public function getBase(): BodyBaseSpec
    {
        return $this->base ?? BodyBaseSpec::humanoid();
    }
}
