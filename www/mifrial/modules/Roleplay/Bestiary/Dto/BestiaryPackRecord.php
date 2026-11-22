<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Прочитанная строка пака существ.
 */
final class BestiaryPackRecord
{
    private const INVALID = 'Pack row is invalid';

    /**
     * Собирает строку.
     *
     * @param int $id Id.
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     * @param bool $active Активность.
     * @param int $sortOrder Порядок.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly string $code,
        private readonly string $name,
        private readonly string $description,
        private readonly string $icon,
        private readonly string $scope,
        private readonly ?int $ownerId,
        private readonly bool $active,
        private readonly int $sortOrder,
    ) {
    }

    /**
     * Строка из нормализованных полей таблицы.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Строка.
     *
     * @throws BestiaryInvalidException Если поле битое.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            BestiaryRowFields::int($fields, 'id', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'code', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'name', self::INVALID),
            BestiaryRowFields::string($fields, 'description', self::INVALID),
            BestiaryRowFields::string($fields, 'icon', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'scope', self::INVALID),
            BestiaryRowFields::nullableInt($fields, 'owner_id', self::INVALID),
            BestiaryRowFields::bool($fields, 'active', self::INVALID),
            BestiaryRowFields::int($fields, 'sort_order', self::INVALID),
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
     * Код пака.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Название пака.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Описание пака.
     *
     * @return string Описание.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Иконка пака.
     *
     * @return string Иконка.
     */
    public function getIcon(): string
    {
        return $this->icon;
    }

    /**
     * Область пака.
     *
     * @return string Scope.
     */
    public function getScope(): string
    {
        return $this->scope;
    }

    /**
     * Владелец личного пака.
     *
     * @return int|null Id или null.
     */
    public function getOwnerId(): ?int
    {
        return $this->ownerId;
    }

    /**
     * Активность пака.
     *
     * @return bool true, если пак включён.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Порядок в списке.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * JSON-вид пака.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'scope' => $this->scope,
            'ownerId' => $this->ownerId,
            'active' => $this->active,
            'sortOrder' => $this->sortOrder,
        ];
    }
}
