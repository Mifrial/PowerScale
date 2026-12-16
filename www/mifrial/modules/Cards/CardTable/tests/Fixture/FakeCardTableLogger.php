<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use Mifrial\Core\Kernel\Interface\Service\ILogger;

/**
 * Логгер, запоминающий ошибки в памяти для unit-тестов журнала.
 */
final class FakeCardTableLogger implements ILogger
{
    /** @var array<int, array{message: string, context: array<string, mixed>}> */
    public array $errors = [];

    /**
     * Пишет ошибку.
     *
     * @param string $message Текст.
     * @param array<string, mixed> $context Контекст.
     *
     * @return void
     */
    public function error(string $message, array $context = []): void
    {
        $this->errors[] = ['message' => $message, 'context' => $context];
    }

    /**
     * Не используется.
     *
     * @param string $message Текст.
     * @param array<string, mixed> $context Контекст.
     *
     * @return void
     */
    public function warning(string $message, array $context = []): void
    {
    }

    /**
     * Не используется.
     *
     * @param string $message Текст.
     * @param array<string, mixed> $context Контекст.
     *
     * @return void
     */
    public function info(string $message, array $context = []): void
    {
    }

    /**
     * Не используется.
     *
     * @param string $message Текст.
     * @param array<string, mixed> $context Контекст.
     *
     * @return void
     */
    public function debug(string $message, array $context = []): void
    {
    }
}
