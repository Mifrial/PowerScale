<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Interface\Service\ICardTableSyncClock;

/**
 * Часы без sleep ОС для тестов SSE-цикла.
 */
final class FakeCardTableSyncClock implements ICardTableSyncClock
{
    public int $ticks = 0;

    /**
     * @param int $remainingLoops Сколько тиков разрешено.
     * @param int $unix Стартовые unix-секунды.
     *
     * @return void
     */
    public function __construct(
        private int $remainingLoops,
        private int $unix = 1_700_000_000,
    ) {
    }

    /**
     * @return int Секунды.
     */
    public function now(): int
    {
        return $this->unix;
    }

    /**
     * @param int $seconds Секунды.
     *
     * @return void
     */
    public function sleep(int $seconds): void
    {
        $this->unix += $seconds;
        $this->ticks++;
        $this->remainingLoops--;
    }

    /**
     * @return bool true, если цикл пора остановить.
     */
    public function isAborted(): bool
    {
        return $this->remainingLoops <= 0;
    }
}
