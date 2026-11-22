<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Вхождение существа в вариацию пака.
 */
final class BestiaryPackCreatureRecord
{
    private const INVALID = 'Pack creature row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param string|null $sectionCode Раздел.
     * @param int $sortOrder Порядок.
     * @param string $creatureName Имя существа из библиотеки.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $variationId,
        private readonly int $creatureId,
        private readonly ?string $sectionCode,
        private readonly int $sortOrder,
        private readonly string $creatureName,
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
            BestiaryRowFields::int($fields, 'variation_id', self::INVALID),
            BestiaryRowFields::int($fields, 'creature_id', self::INVALID),
            BestiaryRowFields::nullableString($fields, 'section_code', self::INVALID),
            BestiaryRowFields::int($fields, 'sort_order', self::INVALID),
            '',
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
     * Вариация вхождения.
     *
     * @return int Id вариации.
     */
    public function getVariationId(): int
    {
        return $this->variationId;
    }

    /**
     * Существо вхождения.
     *
     * @return int Id существа.
     */
    public function getCreatureId(): int
    {
        return $this->creatureId;
    }

    /**
     * Код раздела.
     *
     * @return string|null Код или null.
     */
    public function getSectionCode(): ?string
    {
        return $this->sectionCode;
    }

    /**
     * Порядок вхождения.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Имя существа из библиотеки.
     *
     * @return string Имя.
     */
    public function getCreatureName(): string
    {
        return $this->creatureName;
    }

    /**
     * Вхождение с подписью существа.
     *
     * @param string $creatureName Имя.
     *
     * @return self Вхождение.
     */
    public function withCreatureName(string $creatureName): self
    {
        return new self(
            $this->id,
            $this->variationId,
            $this->creatureId,
            $this->sectionCode,
            $this->sortOrder,
            $creatureName,
        );
    }

    /**
     * JSON-вид вхождения.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'variationId' => $this->variationId,
            'creatureId' => $this->creatureId,
            'sectionCode' => $this->sectionCode,
            'sortOrder' => $this->sortOrder,
            'creatureName' => $this->creatureName,
        ];
    }
}
