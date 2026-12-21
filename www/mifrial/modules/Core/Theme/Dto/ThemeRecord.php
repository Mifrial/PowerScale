<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemeSeeds;
use Mifrial\Core\Theme\Value\ThemeTitle;

/**
 * Прочитанная строка `user_theme` как доменная тема.
 */
final class ThemeRecord
{
    /**
     * Создаёт проверенную запись.
     *
     * @param int $id Id темы.
     * @param int $userId Владелец.
     * @param string $title Название.
     * @param ThemeSeeds $seeds Seed-данные.
     * @param DateTime $createdAt Момент создания.
     * @param DateTime $updatedAt Момент последней записи.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $userId,
        private readonly string $title,
        private readonly ThemeSeeds $seeds,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает тему из строки SmartTable.
     *
     * @param array<string, mixed> $row Поля строки.
     *
     * @return self Запись.
     *
     * @throws ThemeInvalidException Если строка неполна или битая.
     */
    public static function fromNormalized(array $row): self
    {
        $seeds = $row['seeds'] ?? null;
        if (!is_array($seeds)) {
            throw new ThemeInvalidException('Theme record seeds are invalid');
        }

        return new self(
            self::requireInt($row, 'id'),
            self::requireInt($row, 'user_id'),
            ThemeTitle::fromString(self::requireString($row, 'title'))->toString(),
            ThemeSeeds::fromNormalized($seeds),
            self::requireDateTime($row, 'created_at'),
            self::requireDateTime($row, 'updated_at'),
        );
    }

    /**
     * Id темы.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Владелец темы.
     *
     * @return int User id.
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Название темы.
     *
     * @return string Название.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Seed-данные темы.
     *
     * @return ThemeSeeds Seed-данные.
     */
    public function getSeeds(): ThemeSeeds
    {
        return $this->seeds;
    }

    /**
     * Публичная ссылка `user-<id>`.
     *
     * @return string Ссылка.
     */
    public function getRef(): string
    {
        return 'user-' . $this->id;
    }

    /**
     * Момент создания.
     *
     * @return DateTime Момент.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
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
            throw new ThemeInvalidException('Theme record field is invalid: ' . $key);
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
            throw new ThemeInvalidException('Theme record field is invalid: ' . $key);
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
            throw new ThemeInvalidException('Theme record field is invalid: ' . $key);
        }

        return $value;
    }
}
