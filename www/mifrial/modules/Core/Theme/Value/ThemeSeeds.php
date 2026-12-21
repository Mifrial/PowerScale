<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Value;

use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Enum\ThemeMode;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;

/**
 * Строгая форма seed-JSON темы с каноническим порядком ключей.
 */
final class ThemeSeeds
{
    private const KEYS = ['schemaVersion', 'mode', 'primary', 'surface', 'secondary', 'tint'];

    /**
     * Создаёт проверенные seed-данные.
     *
     * @param array<string, mixed> $values Каноническая карта.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Проверяет seed-объект и нормализует hex.
     *
     * @param mixed $value Сырое значение из DTO или БД.
     *
     * @return self Seed-данные.
     *
     * @throws ThemeInvalidException Если форма, режим, версия или цвет недопустимы.
     */
    public static function fromNormalized(mixed $value): self
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ThemeInvalidException('Theme seeds must be an object');
        }

        foreach (array_keys($value) as $key) {
            if (!is_string($key) || !in_array($key, self::KEYS, true)) {
                throw new ThemeInvalidException('Theme seed key is unknown');
            }
        }

        $schemaVersion = $value['schemaVersion'] ?? null;
        if (!is_int($schemaVersion) || $schemaVersion !== ThemeLimits::SEED_SCHEMA_VERSION) {
            throw new ThemeInvalidException('Theme seed schema version is unsupported');
        }

        $mode = $value['mode'] ?? null;
        if (!is_string($mode) || ThemeMode::tryFrom($mode) === null) {
            throw new ThemeInvalidException('Theme seed mode is invalid');
        }

        $normalized = [
            'schemaVersion' => ThemeLimits::SEED_SCHEMA_VERSION,
            'mode' => $mode,
            'primary' => self::normalizeHex($value['primary'] ?? null),
            'surface' => self::normalizeHex($value['surface'] ?? null),
        ];

        if (array_key_exists('secondary', $value)) {
            $normalized['secondary'] = self::normalizeHex($value['secondary']);
        }

        if (array_key_exists('tint', $value)) {
            $normalized['tint'] = self::normalizeHex($value['tint']);
        }

        return new self($normalized);
    }

    /**
     * Возвращает каноническую карту для записи и JSON.
     *
     * @return array<string, mixed> Seed-данные.
     */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * Проверяет и поднимает регистр hex-цвета.
     *
     * @param mixed $value Кандидат.
     *
     * @return string `#RRGGBB`.
     *
     * @throws ThemeInvalidException Если это не полный hex.
     */
    private static function normalizeHex(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            throw new ThemeInvalidException('Theme seed color is invalid');
        }

        return strtoupper($value);
    }
}
