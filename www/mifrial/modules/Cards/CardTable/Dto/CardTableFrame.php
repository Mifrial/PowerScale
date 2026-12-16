<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Кадр SSE-потока стола: курсор, версия и безопасные ключи изменений.
 */
final class CardTableFrame
{
    /**
     * Создаёт кадр.
     *
     * @param int $cursor Курсор outbox.
     * @param int $version Версия стола.
     * @param array<int, array{type: string, id: int}> $keys Ключи изменений.
     *
     * @return void
     */
    public function __construct(
        private readonly int $cursor,
        private readonly int $version,
        private readonly array $keys,
    ) {
    }

    /**
     * Курсор кадра.
     *
     * @return int Курсор.
     */
    public function getCursor(): int
    {
        return $this->cursor;
    }

    /**
     * Версия стола.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Ключи изменений.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    public function getKeys(): array
    {
        return $this->keys;
    }

    /**
     * JSON-представление кадра.
     *
     * @return array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>} Кадр.
     */
    public function toArray(): array
    {
        return [
            'cursor' => $this->cursor,
            'version' => $this->version,
            'keys' => $this->keys,
        ];
    }
}
