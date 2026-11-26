<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский DTO: параметры связываются с полями JSON по имени.

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalBool;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `game.spawnBestiary`.
 */
final class SpawnBestiaryInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $creatureId Существо-источник.
     * @param int $count Число экземпляров.
     * @param array<mixed> $names Явные имена; пустая строка на позиции — маска для этого экземпляра.
     * @param string $idempotencyKey Клиентский UUID.
     * @param OptionalArray $visibility Видимость экземпляров.
     * @param OptionalInt $sessionId Сессия или null для команды уровня игры.
     * @param OptionalInt $variationId Вариация пака бестиария.
     * @param OptionalBool $acknowledgeLoss Подтверждение потери элементов при материализации.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $creatureId,
        public readonly int $count,
        public readonly array $names,
        public readonly string $idempotencyKey,
        public readonly OptionalArray $visibility,
        public readonly OptionalInt $sessionId,
        public readonly OptionalInt $variationId,
        public readonly OptionalBool $acknowledgeLoss,
    ) {
    }
}
