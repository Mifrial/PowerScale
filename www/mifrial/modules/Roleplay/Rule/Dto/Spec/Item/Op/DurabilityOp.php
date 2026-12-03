<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Ветка durability.
 */
final class DurabilityOp implements ItemModifierOp
{
    /**
     * Создаёт ветку.
     *
     * @param ?int $delta Сдвиг.
     * @param ?int $addSize Размер.
     * @param ScalarFormula|null $deltaFormula Добавка к сдвигу или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?int $delta,
        private readonly ?int $addSize,
        private readonly ?ScalarFormula $deltaFormula = null,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'durability';
    }

    /**
     * Сдвиг.
     *
     * @return ?int Значение.
     */
    public function getDelta(): ?int
    {
        return $this->delta;
    }

    /**
     * Размер.
     *
     * @return ?int Значение.
     */
    public function getAddSize(): ?int
    {
        return $this->addSize;
    }

    /**
     * Добавка к сдвигу формулой.
     *
     * @return ScalarFormula|null Узел или null.
     */
    public function getDeltaFormula(): ?ScalarFormula
    {
        return $this->deltaFormula;
    }
}
