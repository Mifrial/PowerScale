<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.updatePack`.
 */
final class UpdateBestiaryPackInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Пак.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param int $sortOrder Порядок.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly string $name,
        public readonly string $description,
        public readonly string $icon,
        public readonly int $sortOrder,
    ) {
    }
}
