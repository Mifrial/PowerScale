<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Dto;

use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModify;

/**
 * Один пассивный state_modify с контекстом источника.
 *
 * Источник — строка состояния или грант способности. `units` — сырое
 * значение строки или уровень блока гранта для `per_unit`.
 */
final class StateModifierSource
{
    /**
     * Создаёт источник.
     *
     * @param StateModify $modify Модификатор.
     * @param string $sourceCode Код источника.
     * @param int $units Единицы для per_unit.
     * @param array<string, int> $parameters Параметры экземпляра способности.
     *
     * @return void
     */
    public function __construct(
        private readonly StateModify $modify,
        private readonly string $sourceCode,
        private readonly int $units,
        private readonly array $parameters = [],
    ) {
    }

    /**
     * Модификатор.
     *
     * @return StateModify Значение.
     */
    public function getModify(): StateModify
    {
        return $this->modify;
    }

    /**
     * Код источника.
     *
     * @return string Значение.
     */
    public function getSourceCode(): string
    {
        return $this->sourceCode;
    }

    /**
     * Единицы per_unit.
     *
     * @return int Значение.
     */
    public function getUnits(): int
    {
        return $this->units;
    }

    /**
     * Параметры формулы источника.
     *
     * @return array<string, int> Значение.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }
}
