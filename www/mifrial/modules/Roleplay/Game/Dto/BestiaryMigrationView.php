<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Отчёт перевода шаблона существа на ревизию игры при спавне.
 */
final class BestiaryMigrationView
{
    /**
     * Собирает отчёт.
     *
     * @param bool $applied Применён ли remap.
     * @param int $fromSpaceId Исходный мир.
     * @param int $fromRevision Исходная ревизия.
     * @param array<int, string> $changes Объяснения «было → стало».
     * @param array<int, string> $problems Сообщения отказов сборки.
     *
     * @return void
     */
    public function __construct(
        public readonly bool $applied,
        public readonly int $fromSpaceId,
        public readonly int $fromRevision,
        public readonly array $changes,
        public readonly array $problems,
    ) {
    }

    /**
     * Разбирает отчёт из результата команды.
     *
     * @param array<string, mixed> $fields Поля.
     *
     * @return self Отчёт.
     *
     * @throws GameInvalidException Если поля битые.
     */
    public static function fromNormalized(array $fields): self
    {
        $applied = $fields['applied'] ?? null;
        $fromSpaceId = $fields['fromSpaceId'] ?? null;
        $fromRevision = $fields['fromRevision'] ?? null;
        $changes = $fields['changes'] ?? null;
        $problems = $fields['problems'] ?? null;
        if (
            !is_bool($applied)
            || !is_int($fromSpaceId)
            || !is_int($fromRevision)
            || !is_array($changes)
            || !is_array($problems)
        ) {
            throw new GameInvalidException('Bestiary migration report is invalid');
        }

        return new self($applied, $fromSpaceId, $fromRevision, array_values($changes), array_values($problems));
    }

    /**
     * JSON-вид отчёта.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'applied' => $this->applied,
            'fromSpaceId' => $this->fromSpaceId,
            'fromRevision' => $this->fromRevision,
            'changes' => $this->changes,
            'problems' => $this->problems,
        ];
    }
}
