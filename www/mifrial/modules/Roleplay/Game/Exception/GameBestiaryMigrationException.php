<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Exception;

use Throwable;

/**
 * Материализация существа потеряет элементы целевой ревизии без подтверждения.
 */
final class GameBestiaryMigrationException extends GameException
{
    /**
     * Создаёт отказ спавна.
     *
     * @param int $creatureId Существо-источник.
     * @param array<int, string> $changes Что изменится при переводе.
     * @param array<int, string> $problems Отказы сборки.
     * @param int $fromSpaceId Мир шаблона.
     * @param int $fromRevision Ревизия шаблона.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        private readonly int $creatureId,
        private readonly array $changes,
        private readonly array $problems,
        private readonly int $fromSpaceId,
        private readonly int $fromRevision,
        ?Throwable $previous = null,
    ) {
        parent::__construct('GAME_BESTIARY_MIGRATION_CONFLICT', 'Creature materialization loses rules', $previous);
    }

    /**
     * Данные отказа для клиента.
     *
     * @return array<string, mixed> Подробности.
     */
    public function getErrorDetails(): array
    {
        return [
            'creatureId' => $this->creatureId,
            'changes' => $this->changes,
            'problems' => $this->problems,
            'fromSpaceId' => $this->fromSpaceId,
            'fromRevision' => $this->fromRevision,
        ];
    }
}
