<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Версия карточного стола для оптимистичных команд (CAS).
 */
final class TableVersion
{
    /**
     * Создаёт версию стола.
     *
     * @param int $tableId Идентификатор стола.
     * @param int $version Номер версии.
     *
     * @return void
     */
    public function __construct(
        private readonly int $tableId,
        private readonly int $version,
    ) {
    }

    /**
     * Идентификатор стола.
     *
     * @return int Id.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Номер версии.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }
}
