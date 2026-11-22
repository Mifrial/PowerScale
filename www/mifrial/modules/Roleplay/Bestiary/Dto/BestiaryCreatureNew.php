<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Присутствующие поля новой записи существа (DEC-079).
 */
final class BestiaryCreatureNew
{
    private const INVALID = 'Creature input is invalid';

    /**
     * Собирает набор полей.
     *
     * @param array<string, mixed> $fields Нормализованные поля.
     *
     * @return void
     */
    private function __construct(
        private readonly array $fields,
    ) {
    }

    /**
     * Принимает входные поля и подставляет значения по умолчанию.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Набор.
     *
     * @throws BestiaryInvalidException Если обязательное поле отсутствует или бито.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self([
            'name' => BestiaryRowFields::nonEmptyString($fields, 'name', self::INVALID),
            'scope' => BestiaryRowFields::nonEmptyString($fields, 'scope', self::INVALID),
            'ownerId' => BestiaryRowFields::nullableInt($fields, 'ownerId', self::INVALID),
            'gameId' => BestiaryRowFields::nullableInt($fields, 'gameId', self::INVALID),
            'baseRaceCode' => BestiaryRowFields::nullableString($fields, 'baseRaceCode', self::INVALID),
            'sourceCreatureId' => BestiaryRowFields::nullableInt($fields, 'sourceCreatureId', self::INVALID),
            'choices' => BestiaryRowFields::assoc($fields, 'choices', self::INVALID),
            'spaceId' => BestiaryRowFields::int($fields, 'spaceId', self::INVALID),
            'revision' => BestiaryRowFields::int($fields, 'revision', self::INVALID),
            'spaceCode' => BestiaryRowFields::nullableString($fields, 'spaceCode', self::INVALID),
            'meta' => BestiaryRowFields::nullableAssoc($fields, 'meta', self::INVALID),
        ]);
    }

    /**
     * Возвращает присутствующие поля.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
