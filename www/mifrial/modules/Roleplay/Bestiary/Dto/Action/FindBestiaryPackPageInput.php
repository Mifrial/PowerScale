<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.findPackPage`.
 */
final class FindBestiaryPackPageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $scope Область.
     * @param OptionalString $query Поиск.
     * @param OptionalInt $cursor Курсор.
     * @param OptionalInt $limit Предел.
     *
     * @return void
     */
    public function __construct(
        public readonly string $scope,
        public readonly OptionalString $query,
        public readonly OptionalInt $cursor,
        public readonly OptionalInt $limit,
    ) {
    }
}
