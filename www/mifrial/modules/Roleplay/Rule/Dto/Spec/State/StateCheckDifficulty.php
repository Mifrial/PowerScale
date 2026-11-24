<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Сложность серверной проверки состояния.
 */
final class StateCheckDifficulty
{
    /**
     * Создаёт сложность.
     *
     * @param string $kind Вид, только exponential.
     * @param int $base Основание.
     *
     * @return void
     */
    public function __construct(
        private readonly string $kind,
        private readonly int $base,
    ) {
    }

    /**
     * Вид.
     *
     * @return string Значение.
     */
    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * Основание.
     *
     * @return int Значение.
     */
    public function getBase(): int
    {
        return $this->base;
    }
}
