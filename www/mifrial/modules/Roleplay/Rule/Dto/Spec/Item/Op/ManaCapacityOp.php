<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

/**
 * Ветка mana_capacity: ёмкость маны без блока хранилища.
 */
final class ManaCapacityOp implements ItemModifierOp
{
    /**
     * Создаёт ветку.
     *
     * @param int|null $set Установка.
     * @param int|null $add Слагаемое.
     *
     * @return void
     */
    public function __construct(
        private readonly ?int $set,
        private readonly ?int $add,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'mana_capacity';
    }

    /**
     * Установка.
     *
     * @return int|null Значение.
     */
    public function getSet(): ?int
    {
        return $this->set;
    }

    /**
     * Слагаемое.
     *
     * @return int|null Значение.
     */
    public function getAdd(): ?int
    {
        return $this->add;
    }
}
