<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Один конфликт авто-remap'а: код, текст и путь в choices.
 */
final class BestiaryConflict
{
    /**
     * Собирает конфликт.
     *
     * @param string $code Код проблемы.
     * @param string $message Текст.
     * @param string|null $path Путь поля choices.
     * @param string|null $stage Стадия C0.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly ?string $path = null,
        public readonly ?string $stage = null,
    ) {
    }

    /**
     * Разбирает строку problems отчёта сборки.
     *
     * @param mixed $row Строка.
     *
     * @return self Конфликт.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public static function fromNormalized(mixed $row): self
    {
        if (!is_array($row) || !is_string($row['code'] ?? null) || !is_string($row['message'] ?? null)) {
            throw new BestiaryInvalidException('Creature conflict row is invalid');
        }

        $path = $row['path'] ?? null;
        $stage = $row['stage'] ?? null;

        return new self(
            $row['code'],
            $row['message'],
            is_string($path) ? $path : null,
            is_string($stage) ? $stage : null,
        );
    }

    /**
     * JSON-вид конфликта.
     *
     * @return array<string, string> JSON.
     */
    public function toArray(): array
    {
        $result = ['code' => $this->code, 'message' => $this->message];
        if ($this->path !== null) {
            $result['path'] = $this->path;
        }

        if ($this->stage !== null) {
            $result['stage'] = $this->stage;
        }

        return $result;
    }
}
