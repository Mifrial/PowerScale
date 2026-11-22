<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;

/**
 * Вход `bestiary.update`.
 */
final class UpdateBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Существо.
     * @param int $expectedVersion Ожидаемая CAS-версия.
     * @param array<string, mixed> $choices Новые choices.
     * @param OptionalArray $meta Описание или пустой объект для очистки.
     * @param OptionalArray $tags Описательные теги.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $expectedVersion,
        public readonly array $choices,
        public readonly OptionalArray $meta,
        public readonly OptionalArray $tags,
    ) {
    }
}
