<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры строки вложения игровой сцены, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneEnclosureRecord;

/**
 * Прочитанная строка `game_scene_enclosure`.
 */
final class GameSceneEnclosureRecord implements ISceneEnclosureRecord
{
    private const INVALID = 'Game scene enclosure row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $sceneId Сцена.
     * @param int $parentBoardId Родительское поле.
     * @param int $childBoardId Вложенное поле.
     * @param array<string|int, mixed> $footprint Контур на родителе.
     * @param int $elevation Вертикальная отметка относительно родителя.
     * @param string|null $label Имя строения или этажа.
     * @param int $sortOrder Порядок.
     * @param DateTime $createdAt Создано.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $sceneId,
        private readonly int $parentBoardId,
        private readonly int $childBoardId,
        private readonly array $footprint,
        private readonly int $elevation,
        private readonly ?string $label,
        private readonly int $sortOrder,
        private readonly DateTime $createdAt,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Запись.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'scene_id', self::INVALID),
            GameRowFields::int($fields, 'parent_board_id', self::INVALID),
            GameRowFields::int($fields, 'child_board_id', self::INVALID),
            GameRowFields::array($fields, 'footprint', self::INVALID),
            GameRowFields::int($fields, 'elevation', self::INVALID),
            GameRowFields::nullableString($fields, 'label', self::INVALID),
            GameRowFields::int($fields, 'sort_order', self::INVALID),
            GameRowFields::dateTime($fields, 'created_at', self::INVALID),
        );
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Сцена.
     *
     * @return int Id сцены.
     */
    public function getSceneId(): int
    {
        return $this->sceneId;
    }

    /**
     * Родительское поле.
     *
     * @return int Id поля.
     */
    public function getParentBoardId(): int
    {
        return $this->parentBoardId;
    }

    /**
     * Вложенное поле.
     *
     * @return int Id поля.
     */
    public function getChildBoardId(): int
    {
        return $this->childBoardId;
    }

    /**
     * Контур.
     *
     * @return array<string|int, mixed> shape.
     */
    public function getFootprint(): array
    {
        return $this->footprint;
    }

    /**
     * Вертикальная отметка относительно родителя.
     *
     * @return int Отметка, единицы сцены.
     */
    public function getElevation(): int
    {
        return $this->elevation;
    }

    /**
     * Имя строения или этажа.
     *
     * @return string|null Подпись или null.
     */
    public function getLabel(): ?string
    {
        return $this->label;
    }

    /**
     * Порядок.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Создано.
     *
     * @return DateTime Дата.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }
}
