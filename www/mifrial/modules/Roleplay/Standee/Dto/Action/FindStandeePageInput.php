<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalBool;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `standee.findPage`.
 */
final class FindStandeePageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param OptionalString $q Подстрока кода или названия.
     * @param OptionalBool $isActive Фильтр активности.
     * @param OptionalBool $isListed Фильтр показа.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly OptionalString $q,
        public readonly OptionalBool $isActive,
        public readonly OptionalBool $isListed,
        public readonly int $limit,
        public readonly int $offset,
    ) {
    }
}
