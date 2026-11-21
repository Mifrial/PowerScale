<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Поля JSON createWithSpace, не порты DI.

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.createWithSpace. Игра рождается в наследнике родительского мира.
 */
final class CreateGameWithSpaceInput implements IActionInput
{
    /**
     * Собирает вход createWithSpace.
     *
     * @param string $name Имя.
     * @param string $status Статус.
     * @param string $visibility Видимость.
     * @param string $joinPolicy Политика входа.
     * @param int $inheritFromSpaceId Мир, с которого делается форк.
     * @param int $inheritRevision Ожидаемая голова родителя.
     * @param int|null $osPointsLimit Потолок ОС.
     * @param int|null $olPointsLimit Потолок ОЛ.
     * @param int|null $orPointsLimit Потолок ОР.
     * @param int|null $moneyLimit Потолок денег.
     * @param string|null $shortDescription Кратко или null.
     * @param string|null $description Текст или null.
     *
     * @return void
     */
    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly string $visibility,
        public readonly string $joinPolicy,
        public readonly int $inheritFromSpaceId,
        public readonly int $inheritRevision,
        public readonly ?int $osPointsLimit,
        public readonly ?int $olPointsLimit,
        public readonly ?int $orPointsLimit,
        public readonly ?int $moneyLimit,
        public readonly ?string $shortDescription = null,
        public readonly ?string $description = null,
    ) {
    }
}
