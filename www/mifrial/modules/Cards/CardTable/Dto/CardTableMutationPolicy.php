<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\CardTable\Enum\TableStatus;

/**
 * Политика проверок мутации стола перед выполнением callback.
 */
final class CardTableMutationPolicy
{
    /**
     * Создаёт политику.
     *
     * @param TableStatus|null $requiredStatus Требуемый статус или null.
     * @param string $seatRequirement Требование стула: none|optional|required.
     * @param array<int, string> $allowedRelations Допустимые роли.
     * @param bool $hostOnly Только хост.
     *
     * @return void
     */
    public function __construct(
        private readonly ?TableStatus $requiredStatus,
        private readonly string $seatRequirement,
        private readonly array $allowedRelations,
        private readonly bool $hostOnly,
    ) {
    }

    /**
     * Политика идущего стола с обязательным стулом.
     *
     * @return self Политика.
     */
    public static function runningSeated(): self
    {
        return new self(TableStatus::RUNNING, 'required', ['host', 'seat'], false);
    }

    /**
     * Требуемый статус.
     *
     * @return TableStatus|null Статус.
     */
    public function getRequiredStatus(): ?TableStatus
    {
        return $this->requiredStatus;
    }

    /**
     * Требование стула.
     *
     * @return string none|optional|required.
     */
    public function getSeatRequirement(): string
    {
        return $this->seatRequirement;
    }

    /**
     * Допустимые роли.
     *
     * @return array<int, string> Роли.
     */
    public function getAllowedRelations(): array
    {
        return $this->allowedRelations;
    }

    /**
     * Только хост.
     *
     * @return bool Признак.
     */
    public function isHostOnly(): bool
    {
        return $this->hostOnly;
    }
}
