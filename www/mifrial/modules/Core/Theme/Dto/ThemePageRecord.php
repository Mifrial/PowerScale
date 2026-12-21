<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemePageKey;
use Mifrial\Core\Theme\Value\ThemeRef;

/**
 * Прочитанная строка `user_theme_page` с проверенными ключом и ссылкой.
 */
final class ThemePageRecord
{
    /**
     * Создаёт проверенную запись.
     *
     * @param int $id Id строки.
     * @param int $userId Владелец.
     * @param string $pageKey Ключ страницы.
     * @param string $themeRef Ссылка на тему.
     * @param DateTime $updatedAt Момент последней записи.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $userId,
        private readonly string $pageKey,
        private readonly string $themeRef,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает назначение из строки SmartTable.
     *
     * @param array<string, mixed> $row Поля строки.
     *
     * @return self Запись.
     *
     * @throws ThemeInvalidException Если строка неполна или битая.
     */
    public static function fromNormalized(array $row): self
    {
        return new self(
            self::requireInt($row, 'id'),
            self::requireInt($row, 'user_id'),
            ThemePageKey::fromString(self::requireString($row, 'page_key'))->toString(),
            ThemeRef::fromString(self::requireString($row, 'theme_ref'))->toString(),
            self::requireDateTime($row, 'updated_at'),
        );
    }

    /**
     * Id строки.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Владелец назначения.
     *
     * @return int User id.
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Ключ страницы.
     *
     * @return string Ключ.
     */
    public function getPageKey(): string
    {
        return $this->pageKey;
    }

    /**
     * Ссылка на тему страницы.
     *
     * @return string Ссылка.
     */
    public function getThemeRef(): string
    {
        return $this->themeRef;
    }

    /**
     * Момент последней записи.
     *
     * @return DateTime Момент.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    /**
     * Обязательное целое строки.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Колонка.
     *
     * @return int Значение.
     *
     * @throws ThemeInvalidException Если тип неверен.
     */
    private static function requireInt(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (!is_int($value)) {
            throw new ThemeInvalidException('Theme page field is invalid: ' . $key);
        }

        return $value;
    }

    /**
     * Обязательная строка строки.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Колонка.
     *
     * @return string Значение.
     *
     * @throws ThemeInvalidException Если тип неверен.
     */
    private static function requireString(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new ThemeInvalidException('Theme page field is invalid: ' . $key);
        }

        return $value;
    }

    /**
     * Обязательный момент строки.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Колонка.
     *
     * @return DateTime Значение.
     *
     * @throws ThemeInvalidException Если тип неверен.
     */
    private static function requireDateTime(array $row, string $key): DateTime
    {
        $value = $row[$key] ?? null;
        if (!$value instanceof DateTime) {
            throw new ThemeInvalidException('Theme page field is invalid: ' . $key);
        }

        return $value;
    }
}
