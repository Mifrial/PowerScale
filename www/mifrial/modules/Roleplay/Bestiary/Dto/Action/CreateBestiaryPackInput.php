<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.createPack`.
 */
final class CreateBestiaryPackInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param string $scope Область.
     * @param int $sortOrder Порядок.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $description,
        public readonly string $icon,
        public readonly string $scope,
        public readonly int $sortOrder,
    ) {
    }
}
