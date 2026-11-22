<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Вариация пака. Дополнительные поля контекста нужны порту B7.
 */
final class BestiaryPackVariationRecord
{
    private const INVALID = 'Pack variation row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $packId Пак.
     * @param string $packCode Код пака.
     * @param string $packName Название пака.
     * @param string $packScope Область пака.
     * @param bool $packActive Активность пака.
     * @param int $spaceId Мир правил.
     * @param string $spaceCode Код мира (снимок).
     * @param string $spaceName Имя мира (живое, через порт).
     * @param int $revision Ревизия.
     * @param int|null $sourceVariationId Вариация-источник.
     * @param bool $active Активность вариации.
     * @param bool $canWrite Право записи в пак.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $packId,
        private readonly string $packCode,
        private readonly string $packName,
        private readonly string $packScope,
        private readonly bool $packActive,
        private readonly int $spaceId,
        private readonly string $spaceCode,
        private readonly string $spaceName,
        private readonly int $revision,
        private readonly ?int $sourceVariationId,
        private readonly bool $active,
        private readonly bool $canWrite,
    ) {
    }

    /**
     * Строка из нормализованных полей таблицы.
     *
     * @param array<string, mixed> $fields Колонки (могут включать поля пака и can_write).
     *
     * @return self Строка.
     *
     * @throws BestiaryInvalidException Если поле битое.
     */
    public static function fromNormalized(array $fields): self
    {
        $fields = array_merge([
            'pack_code' => '',
            'pack_name' => '',
            'pack_scope' => '',
            'pack_active' => true,
            'space_name' => '',
            'can_write' => false,
        ], $fields);

        return new self(
            BestiaryRowFields::int($fields, 'id', self::INVALID),
            BestiaryRowFields::int($fields, 'pack_id', self::INVALID),
            BestiaryRowFields::string($fields, 'pack_code', self::INVALID),
            BestiaryRowFields::string($fields, 'pack_name', self::INVALID),
            BestiaryRowFields::string($fields, 'pack_scope', self::INVALID),
            BestiaryRowFields::bool($fields, 'pack_active', self::INVALID),
            BestiaryRowFields::int($fields, 'space_id', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'space_code', self::INVALID),
            BestiaryRowFields::string($fields, 'space_name', self::INVALID),
            BestiaryRowFields::int($fields, 'revision', self::INVALID),
            BestiaryRowFields::nullableInt($fields, 'source_variation_id', self::INVALID),
            BestiaryRowFields::bool($fields, 'active', self::INVALID),
            BestiaryRowFields::bool($fields, 'can_write', self::INVALID),
        );
    }

    /**
     * Вариация с контекстом пака и правом записи (для порта B7 и вида пака).
     *
     * @param BestiaryPackRecord $pack Пак.
     * @param bool $canWrite Право записи в пак.
     *
     * @return self Запись.
     */
    public function withPackContext(BestiaryPackRecord $pack, bool $canWrite): self
    {
        return new self(
            $this->id,
            $this->packId,
            $pack->getCode(),
            $pack->getName(),
            $pack->getScope(),
            $pack->isActive(),
            $this->spaceId,
            $this->spaceCode,
            $this->spaceName,
            $this->revision,
            $this->sourceVariationId,
            $this->active,
            $canWrite,
        );
    }

    /**
     * Подставляет живое имя мира, сохранённый код остаётся снимком.
     *
     * @param string $spaceName Имя мира.
     *
     * @return self Запись.
     */
    public function withSpaceName(string $spaceName): self
    {
        return new self(
            $this->id,
            $this->packId,
            $this->packCode,
            $this->packName,
            $this->packScope,
            $this->packActive,
            $this->spaceId,
            $this->spaceCode,
            $spaceName,
            $this->revision,
            $this->sourceVariationId,
            $this->active,
            $this->canWrite,
        );
    }

    /**
     * Id вариации.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Пак вариации.
     *
     * @return int Id пака.
     */
    public function getPackId(): int
    {
        return $this->packId;
    }

    /**
     * Код пака.
     *
     * @return string Код.
     */
    public function getPackCode(): string
    {
        return $this->packCode;
    }

    /**
     * Название пака.
     *
     * @return string Название.
     */
    public function getPackName(): string
    {
        return $this->packName;
    }

    /**
     * Область пака.
     *
     * @return string Scope.
     */
    public function getPackScope(): string
    {
        return $this->packScope;
    }

    /**
     * Активность пака.
     *
     * @return bool true, если пак включён.
     */
    public function isPackActive(): bool
    {
        return $this->packActive;
    }

    /**
     * Мир правил.
     *
     * @return int Id.
     */
    public function getSpaceId(): int
    {
        return $this->spaceId;
    }

    /**
     * Код мира.
     *
     * @return string Код.
     */
    public function getSpaceCode(): string
    {
        return $this->spaceCode;
    }

    /**
     * Имя мира.
     *
     * @return string Имя.
     */
    public function getSpaceName(): string
    {
        return $this->spaceName;
    }

    /**
     * Ревизия правил.
     *
     * @return int Ревизия.
     */
    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * Вариация-источник.
     *
     * @return int|null Id или null.
     */
    public function getSourceVariationId(): ?int
    {
        return $this->sourceVariationId;
    }

    /**
     * Активность вариации.
     *
     * @return bool true, если вариация включена.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Право записи в пак.
     *
     * @return bool true, если актор может менять содержимое пака.
     */
    public function canWrite(): bool
    {
        return $this->canWrite;
    }

    /**
     * JSON-вид вариации.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'packId' => $this->packId,
            'packCode' => $this->packCode,
            'packName' => $this->packName,
            'packScope' => $this->packScope,
            'packActive' => $this->packActive,
            'spaceId' => $this->spaceId,
            'spaceCode' => $this->spaceCode,
            'spaceName' => $this->spaceName,
            'revision' => $this->revision,
            'sourceVariationId' => $this->sourceVariationId,
            'active' => $this->active,
            'canWrite' => $this->canWrite,
        ];
    }
}
