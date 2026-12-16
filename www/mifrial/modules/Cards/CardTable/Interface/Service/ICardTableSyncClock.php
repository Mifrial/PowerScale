<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

/**
 * Время, пауза и обрыв для цикла SSE-потока стола.
 */
interface ICardTableSyncClock
{
    /**
     * Текущие unix-секунды.
     *
     * @return int Секунды.
     */
    public function now(): int;

    /**
     * Пауза до следующего тика.
     *
     * @param int $seconds Секунды.
     *
     * @return void
     */
    public function sleep(int $seconds): void;

    /**
     * Клиент закрыл соединение.
     *
     * @return bool true, если цикл пора остановить.
     */
    public function isAborted(): bool;
}
