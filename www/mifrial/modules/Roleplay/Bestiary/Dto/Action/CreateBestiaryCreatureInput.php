<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский DTO действия: параметры связываются с полями JSON по имени.

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.create`.
 */
final class CreateBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $name Имя существа.
     * @param string $scope Область: personal, shared или game.
     * @param array<string, mixed> $choices Кастомизация.
     * @param OptionalString $baseRaceCode Раса-основа.
     * @param OptionalInt $sourceCreatureId Существо-основа.
     * @param OptionalInt $spaceId Мир для personal/shared.
     * @param OptionalInt $revision Ревизия для personal/shared.
     * @param OptionalInt $gameId Игра для game.
     * @param OptionalArray $meta Описание.
     * @param OptionalArray $tags Описательные теги.
     *
     * @return void
     */
    public function __construct(
        public readonly string $name,
        public readonly string $scope,
        public readonly array $choices,
        public readonly OptionalString $baseRaceCode,
        public readonly OptionalInt $sourceCreatureId,
        public readonly OptionalInt $spaceId,
        public readonly OptionalInt $revision,
        public readonly OptionalInt $gameId,
        public readonly OptionalArray $meta,
        public readonly OptionalArray $tags,
    ) {
    }
}
