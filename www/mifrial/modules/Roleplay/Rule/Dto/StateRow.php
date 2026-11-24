<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Строка состояния, которую видит формула.
 *
 * Проекция не хранит тип состояния: dimensional-строка несёт
 * `dimensionalValue`, остальные — `value` (flag — 1).
 */
final class StateRow
{
    /**
     * Создаёт строку.
     *
     * @param string $code Код состояния.
     * @param int|null $value Целое значение (flag — 1).
     * @param DimensionalNumber|null $dimensionalValue Размерное значение.
     * @param array<string, mixed> $parameters Параметры экземпляра.
     * @param bool $derived Производная проекция, а не stored/runtime строка.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly ?int $value = null,
        private readonly ?DimensionalNumber $dimensionalValue = null,
        private readonly array $parameters = [],
        private readonly bool $derived = false,
    ) {
    }

    /**
     * Код состояния.
     *
     * @return string Значение.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Целое значение.
     *
     * @return int|null Значение или null.
     */
    public function getValue(): ?int
    {
        return $this->value;
    }

    /**
     * Размерное значение.
     *
     * @return DimensionalNumber|null Значение или null.
     */
    public function getDimensionalValue(): ?DimensionalNumber
    {
        return $this->dimensionalValue;
    }

    /**
     * Параметры экземпляра.
     *
     * @return array<string, mixed> Значение.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Производная проекция.
     *
     * @return bool Значение.
     */
    public function isDerived(): bool
    {
        return $this->derived;
    }

    /**
     * Параметр строки. Нет ключа или null — null.
     *
     * @param string $code Код параметра.
     *
     * @return mixed Значение или null.
     */
    public function findParameter(string $code): mixed
    {
        return $this->parameters[$code] ?? null;
    }

    /**
     * Параметр задан и не null.
     *
     * @param string $code Код параметра.
     *
     * @return bool Значение.
     */
    public function hasParameter(string $code): bool
    {
        return array_key_exists($code, $this->parameters) && $this->parameters[$code] !== null;
    }

    /**
     * Числовая проекция строки.
     *
     * @return int Значение.
     */
    public function toScalar(): int
    {
        return $this->dimensionalValue !== null
            ? $this->dimensionalValue->toInteger()
            : ($this->value ?? 0);
    }
}
