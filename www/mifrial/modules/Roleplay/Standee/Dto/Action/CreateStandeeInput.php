<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `standee.create`.
 */
final class CreateStandeeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $code Код набора.
     * @param string $title Название.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $title,
    ) {
    }
}
