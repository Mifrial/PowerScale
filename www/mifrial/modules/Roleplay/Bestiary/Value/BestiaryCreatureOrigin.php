<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Value;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryRowFields;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Происхождение существа: владелец, игра, раса-основа и lineage.
 */
final class BestiaryCreatureOrigin
{
    private const INVALID = 'Creature origin is invalid';

    /**
     * Собирает происхождение.
     *
     * @param int|null $ownerId Владелец.
     * @param int|null $gameId Игра.
     * @param string|null $baseRaceCode Раса-основа.
     * @param int|null $sourceCreatureId Исходное существо.
     *
     * @return void
     */
    private function __construct(
        private readonly ?int $ownerId,
        private readonly ?int $gameId,
        private readonly ?string $baseRaceCode,
        private readonly ?int $sourceCreatureId,
    ) {
    }

    /**
     * Читает происхождение из нормализованной строки.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Происхождение.
     *
     * @throws BestiaryInvalidException Если поле бито.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            BestiaryRowFields::nullableInt($fields, 'owner_id', self::INVALID),
            BestiaryRowFields::nullableInt($fields, 'game_id', self::INVALID),
            BestiaryRowFields::nullableString($fields, 'base_race_code', self::INVALID),
            BestiaryRowFields::nullableInt($fields, 'source_creature_id', self::INVALID),
        );
    }

    /**
     * Владелец личной части.
     *
     * @return int|null Id или null.
     */
    public function getOwnerId(): ?int
    {
        return $this->ownerId;
    }

    /**
     * Игра игровой области.
     *
     * @return int|null Id или null.
     */
    public function getGameId(): ?int
    {
        return $this->gameId;
    }

    /**
     * Код расы-основы.
     *
     * @return string|null Код или null.
     */
    public function getBaseRaceCode(): ?string
    {
        return $this->baseRaceCode;
    }

    /**
     * Существо, от которого скопировано.
     *
     * @return int|null Id или null.
     */
    public function getSourceCreatureId(): ?int
    {
        return $this->sourceCreatureId;
    }
}
