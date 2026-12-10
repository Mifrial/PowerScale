<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход character.setAppearance: косметический выбор без версии листа.
 */
final class SetCharacterAppearanceInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Персонаж.
     * @param mixed $appearance Выбор внешности или null.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly mixed $appearance = null,
    ) {
    }
}
