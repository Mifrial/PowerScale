<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Тик: проверка целочисленного параметра строки.
 */
final class ParameterCheckTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $checkCode Код проверки.
     * @param string $parameter Код параметра.
     * @param string $onSuccess Что писать при успехе (только add_rating).
     * @param string|int $clampMax Потолок: value или число.
     * @param ScalarFormula $difficulty Сложность проверки.
     *
     * @return void
     */
    public function __construct(
        private readonly string $checkCode,
        private readonly string $parameter,
        private readonly string $onSuccess,
        private readonly string|int $clampMax,
        private readonly ScalarFormula $difficulty,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'parameter_check';
    }

    /**
     * Проверка.
     *
     * @return string Значение.
     */
    public function getCheckCode(): string
    {
        return $this->checkCode;
    }

    /**
     * Параметр.
     *
     * @return string Значение.
     */
    public function getParameter(): string
    {
        return $this->parameter;
    }

    /**
     * Действие успеха.
     *
     * @return string Значение.
     */
    public function getOnSuccess(): string
    {
        return $this->onSuccess;
    }

    /**
     * Потолок.
     *
     * @return string|int Значение.
     */
    public function getClampMax(): string|int
    {
        return $this->clampMax;
    }

    /**
     * Сложность.
     *
     * @return ScalarFormula Значение.
     */
    public function getDifficulty(): ScalarFormula
    {
        return $this->difficulty;
    }
}
