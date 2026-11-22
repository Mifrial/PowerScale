<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Прочитанная строка раздела пака.
 */
final class BestiarySectionRecord
{
    private const INVALID = 'Pack section row is invalid';

    /**
     * Собирает строку.
     *
     * @param int $id Id.
     * @param int $packId Пак.
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string|null $parentCode Родитель.
     * @param int $sortOrder Порядок.
     * @param string $icon Иконка.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $packId,
        private readonly string $code,
        private readonly string $name,
        private readonly string $description,
        private readonly ?string $parentCode,
        private readonly int $sortOrder,
        private readonly string $icon,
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
            BestiaryRowFields::int($fields, 'pack_id', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'code', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'name', self::INVALID),
            BestiaryRowFields::string($fields, 'description', self::INVALID),
            BestiaryRowFields::nullableString($fields, 'parent_code', self::INVALID),
            BestiaryRowFields::int($fields, 'sort_order', self::INVALID),
            BestiaryRowFields::string($fields, 'icon', self::INVALID),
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
     * Пак раздела.
     *
     * @return int Id пака.
     */
    public function getPackId(): int
    {
        return $this->packId;
    }

    /**
     * Код раздела.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Название раздела.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Описание раздела.
     *
     * @return string Описание.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Код родительского раздела.
     *
     * @return string|null Код или null.
     */
    public function getParentCode(): ?string
    {
        return $this->parentCode;
    }

    /**
     * Порядок раздела.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Иконка раздела.
     *
     * @return string Иконка.
     */
    public function getIcon(): string
    {
        return $this->icon;
    }

    /**
     * JSON-вид раздела.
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
            'parentCode' => $this->parentCode,
            'sortOrder' => $this->sortOrder,
            'icon' => $this->icon,
        ];
    }
}
