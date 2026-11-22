<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.publish`.
 */
final class PublishBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Существо.
     * @param string $targetScope Цель: personal или shared.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $targetScope,
    ) {
    }
}
