<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Схема параметра экземпляра состояния.
 */
final class StateParameter
{
    /**
     * Создаёт параметр.
     *
     * @param string $code Код.
     * @param string $type Закрытый тип.
     * @param bool $hasDefault Явно задан дефолт (даже null).
     * @param mixed $default Дефолт.
     * @param int|null $min Нижняя граница.
     * @param int|null $max Верхняя граница.
     * @param bool $required Обязателен при создании.
     * @param int|null $maxChoices Потолок выбора у типа `code`.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $type,
        private readonly bool $hasDefault,
        private readonly mixed $default,
        private readonly ?int $min,
        private readonly ?int $max,
        private readonly bool $required,
        private readonly ?int $maxChoices = null,
    ) {
    }

    /**
     * Код.
     *
     * @return string Значение.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Тип.
     *
     * @return string Значение.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Дефолт задан явно.
     *
     * @return bool Значение.
     */
    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    /**
     * Дефолт. Осмысленен только при hasDefault().
     *
     * @return mixed Значение.
     */
    public function getDefault(): mixed
    {
        return $this->default;
    }

    /**
     * Нижняя граница.
     *
     * @return int|null Значение.
     */
    public function getMin(): ?int
    {
        return $this->min;
    }

    /**
     * Верхняя граница.
     *
     * @return int|null Значение.
     */
    public function getMax(): ?int
    {
        return $this->max;
    }

    /**
     * Обязателен при создании.
     *
     * @return bool Значение.
     */
    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * Потолок выбора кодов эффектов. Осмысленен только для типа `code`.
     *
     * @return int|null Значение.
     */
    public function getMaxChoices(): ?int
    {
        return $this->maxChoices;
    }
}
