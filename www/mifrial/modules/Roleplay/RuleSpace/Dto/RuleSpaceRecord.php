<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Поля sidecar — смысл Record, не порты.
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры Record — контракт чтения строки, а не сценарий.

namespace Mifrial\Roleplay\RuleSpace\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;

/**
 * Прочитанный мир правил.
 */
final class RuleSpaceRecord
{
    /**
     * @var array<int, string>
     */
    private const FIELD_NAMES = [
        'space_id',
        'code',
        'name',
        'owner_id',
        'description',
        'published_read',
        'active',
        'created_at',
    ];

    /**
     * Создаёт запись.
     *
     * @param int $spaceId Id часов / мира.
     * @param string $code Ключ URL.
     * @param string $name Подпись.
     * @param int $ownerId Владелец.
     * @param string $description Текст.
     * @param string $publishedRead Кто читает опубликованный срез: owner или all.
     * @param bool $active Включён.
     * @param DateTime $createdAt Создание.
     * @param int|null $osPointsLimit Дефолт потолка ОС для новых игр.
     * @param int|null $orPointsLimit Дефолт потолка ОР для новых игр.
     * @param int|null $moneyLimit Дефолт потолка денег для новых игр.
     * @param int|null $inheritedFromSpaceId Родитель при форке или null.
     * @param int|null $inheritedRevision Ревизия родителя при форке или null.
     * @param int|null $mergeBaseRevision Ревизия базы мерджа или null.
     *
     * @return void
     */
    private function __construct(
        private readonly int $spaceId,
        private readonly string $code,
        private readonly string $name,
        private readonly int $ownerId,
        private readonly string $description,
        private readonly string $publishedRead,
        private readonly bool $active,
        private readonly DateTime $createdAt,
        private readonly ?int $osPointsLimit = null,
        private readonly ?int $orPointsLimit = null,
        private readonly ?int $moneyLimit = null,
        private readonly ?int $inheritedFromSpaceId = null,
        private readonly ?int $inheritedRevision = null,
        private readonly ?int $mergeBaseRevision = null,
    ) {
    }

    /**
     * Собирает Record из строки sidecar.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Мир.
     *
     * @throws RuleSpaceInvalidException Если строка неполная.
     */
    public static function fromNormalized(array $fields): self
    {
        foreach (self::FIELD_NAMES as $fieldName) {
            if (!array_key_exists($fieldName, $fields)) {
                throw new RuleSpaceInvalidException('Rule space record is incomplete');
            }
        }

        return new self(
            self::requireInt($fields['space_id']),
            self::requireString($fields['code']),
            self::requireString($fields['name']),
            self::requireInt($fields['owner_id']),
            self::requireString($fields['description']),
            self::requireString($fields['published_read']),
            self::requireBool($fields['active']),
            self::requireDateTime($fields['created_at']),
            self::requireNullableInt($fields['os_points_limit'] ?? null),
            self::requireNullableInt($fields['or_points_limit'] ?? null),
            self::requireNullableInt($fields['money_limit'] ?? null),
            self::requireNullableInt($fields['inherited_from_space_id'] ?? null),
            self::requireNullableInt($fields['inherited_revision'] ?? null),
            self::requireNullableInt($fields['merge_base_revision'] ?? null),
        );
    }

    /**
     * Id мира (= space_id часов).
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->spaceId;
    }

    /**
     * Ключ URL.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Владелец мира.
     *
     * @return int User id.
     */
    public function getOwnerId(): int
    {
        return $this->ownerId;
    }

    /**
     * Описание.
     *
     * @return string Текст.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Кто читает опубликованный мир по HTTP.
     *
     * @return string owner или all.
     */
    public function getPublishedRead(): string
    {
        return $this->publishedRead;
    }

    /**
     * Включён в продукте.
     *
     * @return bool true, если активен.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Создание мира.
     *
     * @return DateTime UTC.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Дефолт потолка ОС для новых игр.
     *
     * @return int|null Значение или null, если лимит не задан.
     */
    public function getOsPointsLimit(): ?int
    {
        return $this->osPointsLimit;
    }

    /**
     * Дефолт потолка ОР для новых игр.
     *
     * @return int|null Значение или null, если лимит не задан.
     */
    public function getOrPointsLimit(): ?int
    {
        return $this->orPointsLimit;
    }

    /**
     * Дефолт потолка денег для новых игр.
     *
     * @return int|null Значение или null, если лимит не задан.
     */
    public function getMoneyLimit(): ?int
    {
        return $this->moneyLimit;
    }

    /**
     * Мир, от которого сделан форк.
     *
     * @return int|null Id или null, если наследования не было.
     */
    public function getInheritedFromSpaceId(): ?int
    {
        return $this->inheritedFromSpaceId;
    }

    /**
     * Ревизия родителя на момент форка.
     *
     * @return int|null Номер или null.
     */
    public function getInheritedRevision(): ?int
    {
        return $this->inheritedRevision;
    }

    /**
     * Ревизия основного пространства, принятая за базу мерджа.
     *
     * @return int|null Номер или null.
     */
    public function getMergeBaseRevision(): ?int
    {
        return $this->mergeBaseRevision;
    }

    /**
     * Целое или null, иначе неполный Record.
     *
     * @param mixed $value Значение.
     *
     * @return int|null Целое или null.
     *
     * @throws RuleSpaceInvalidException Если не int и не null.
     */
    private static function requireNullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        return self::requireInt($value);
    }

    /**
     * Целое, иначе неполный Record.
     *
     * @param mixed $value Значение.
     *
     * @return int Целое.
     *
     * @throws RuleSpaceInvalidException Если не int.
     */
    private static function requireInt(mixed $value): int
    {
        if (!is_int($value)) {
            throw new RuleSpaceInvalidException('Rule space record is incomplete');
        }

        return $value;
    }

    /**
     * Строка, иначе неполный Record.
     *
     * @param mixed $value Значение.
     *
     * @return string Строка.
     *
     * @throws RuleSpaceInvalidException Если не строка.
     */
    private static function requireString(mixed $value): string
    {
        if (!is_string($value)) {
            throw new RuleSpaceInvalidException('Rule space record is incomplete');
        }

        return $value;
    }

    /**
     * Bool, иначе неполный Record.
     *
     * @param mixed $value Значение.
     *
     * @return bool Флаг.
     *
     * @throws RuleSpaceInvalidException Если не bool.
     */
    private static function requireBool(mixed $value): bool
    {
        if (!is_bool($value)) {
            throw new RuleSpaceInvalidException('Rule space record is incomplete');
        }

        return $value;
    }

    /**
     * DateTime ядра, иначе неполный Record.
     *
     * @param mixed $value Значение.
     *
     * @return DateTime UTC.
     *
     * @throws RuleSpaceInvalidException Если не DateTime.
     */
    private static function requireDateTime(mixed $value): DateTime
    {
        if (!$value instanceof DateTime) {
            throw new RuleSpaceInvalidException('Rule space record is incomplete');
        }

        return $value;
    }
}
