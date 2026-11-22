<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Value\BestiaryCreatureOrigin;

/**
 * Прочитанная строка существа.
 */
final class BestiaryCreatureRecord
{
    private const INVALID = 'Creature row is invalid';

    /**
     * Собирает строку.
     *
     * @param int $id Id.
     * @param string $name Имя.
     * @param string $scope Область.
     * @param BestiaryCreatureOrigin $origin Происхождение.
     * @param array<string, mixed> $version Лист.
     * @param int $actualVersion CAS.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly string $name,
        private readonly string $scope,
        private readonly BestiaryCreatureOrigin $origin,
        private readonly array $version,
        private readonly int $actualVersion,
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
            BestiaryRowFields::nonEmptyString($fields, 'name', self::INVALID),
            BestiaryRowFields::nonEmptyString($fields, 'scope', self::INVALID),
            BestiaryCreatureOrigin::fromNormalized($fields),
            BestiaryRowFields::assoc($fields, 'version', self::INVALID),
            BestiaryRowFields::int($fields, 'actual_version', self::INVALID),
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
     * Имя существа.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Область существа.
     *
     * @return string scope.
     */
    public function getScope(): string
    {
        return $this->scope;
    }

    /**
     * Владелец личной части.
     *
     * @return int|null Id или null.
     */
    public function getOwnerId(): ?int
    {
        return $this->origin->getOwnerId();
    }

    /**
     * Игра игровой области.
     *
     * @return int|null Id или null.
     */
    public function getGameId(): ?int
    {
        return $this->origin->getGameId();
    }

    /**
     * Код расы-основы.
     *
     * @return string|null Код или null.
     */
    public function getBaseRaceCode(): ?string
    {
        return $this->origin->getBaseRaceCode();
    }

    /**
     * Существо, от которого скопировано.
     *
     * @return int|null Id или null.
     */
    public function getSourceCreatureId(): ?int
    {
        return $this->origin->getSourceCreatureId();
    }

    /**
     * Лист npc.version.
     *
     * @return array<string, mixed> JSON.
     */
    public function getVersion(): array
    {
        return $this->version;
    }

    /**
     * Технический CAS.
     *
     * @return int Счётчик.
     */
    public function getActualVersion(): int
    {
        return $this->actualVersion;
    }
}
