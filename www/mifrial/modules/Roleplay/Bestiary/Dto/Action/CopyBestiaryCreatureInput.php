<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский DTO действия: параметры связываются с полями JSON по имени.

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `bestiary.copyTo`.
 */
final class CopyBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $creatureId Исходное существо.
     * @param string $targetScope Цель: personal, shared или game.
     * @param OptionalInt $gameId Игра для game-области.
     * @param OptionalInt $targetSpaceId Мир для personal/shared.
     * @param OptionalInt $targetRevision Ревизия для personal/shared.
     * @param OptionalArray $choices Исправленные после конфликта choices.
     *
     * @return void
     */
    public function __construct(
        public readonly int $creatureId,
        public readonly string $targetScope,
        public readonly OptionalInt $gameId,
        public readonly OptionalInt $targetSpaceId,
        public readonly OptionalInt $targetRevision,
        public readonly OptionalArray $choices,
    ) {
    }
}
