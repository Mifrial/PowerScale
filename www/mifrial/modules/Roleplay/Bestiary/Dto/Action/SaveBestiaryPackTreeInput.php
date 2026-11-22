<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.savePackTree`.
 */
final class SaveBestiaryPackTreeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Пак.
     * @param array<mixed> $sections Полное дерево разделов.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly array $sections,
    ) {
    }
}
