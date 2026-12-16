<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Interface\Service\ICardTableSyncClock;

/**
 * Системные часы потока: time, sleep и connection_aborted.
 */
final class SystemCardTableSyncClock implements ICardTableSyncClock
{
    /**
     * Текущие unix-секунды.
     *
     * @return int Секунды.
     */
    public function now(): int
    {
        return time();
    }

    /**
     * Пауза до следующего тика.
     *
     * @param int $seconds Секунды.
     *
     * @return void
     */
    public function sleep(int $seconds): void
    {
        sleep($seconds);
    }

    /**
     * Клиент закрыл соединение.
     *
     * @return bool true, если цикл пора остановить.
     */
    public function isAborted(): bool
    {
        return connection_aborted() === 1;
    }
}
