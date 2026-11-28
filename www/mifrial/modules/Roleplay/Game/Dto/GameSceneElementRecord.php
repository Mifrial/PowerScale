<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры строки элемента игровой сцены, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneElementRecord;

/**
 * Прочитанная строка `game_scene_element`.
 */
final class GameSceneElementRecord implements ISceneElementRecord
{
    private const INVALID = 'Game scene element row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $boardId Поле.
     * @param int|null $sourceElementId Исходный элемент.
     * @param string $kind Тип.
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array<string|int, mixed> $props Свойства типа.
     * @param int $sortOrder Порядок.
     * @param int|null $targetBoardId Целевое поле проёма.
     * @param int|null $assetFileId Ассет декора.
     * @param DateTime $createdAt Создан.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $boardId,
        private readonly ?int $sourceElementId,
        private readonly string $kind,
        private readonly array $shape,
        private readonly array $props,
        private readonly int $sortOrder,
        private readonly ?int $targetBoardId,
        private readonly ?int $assetFileId,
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
            GameRowFields::int($fields, 'board_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'source_element_id', self::INVALID),
            GameRowFields::string($fields, 'kind', self::INVALID),
            GameRowFields::array($fields, 'shape', self::INVALID),
            GameRowFields::optionalArray($fields, 'props', self::INVALID),
            GameRowFields::int($fields, 'sort_order', self::INVALID),
            GameRowFields::nullableInt($fields, 'target_board_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'asset_file_id', self::INVALID),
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
     * Поле.
     *
     * @return int Id поля.
     */
    public function getBoardId(): int
    {
        return $this->boardId;
    }

    /**
     * Исходный элемент.
     *
     * @return int|null Id или null.
     */
    public function getSourceElementId(): ?int
    {
        return $this->sourceElementId;
    }

    /**
     * Тип.
     *
     * @return string kind.
     */
    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * Геометрия.
     *
     * @return array<string|int, mixed> shape.
     */
    public function getShape(): array
    {
        return $this->shape;
    }

    /**
     * Свойства.
     *
     * @return array<string|int, mixed> props.
     */
    public function getProps(): array
    {
        return $this->props;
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
     * Целевое поле.
     *
     * @return int|null Id поля или null.
     */
    public function getTargetBoardId(): ?int
    {
        return $this->targetBoardId;
    }

    /**
     * Ассет.
     *
     * @return int|null Id файла или null.
     */
    public function getAssetFileId(): ?int
    {
        return $this->assetFileId;
    }

    /**
     * Создан.
     *
     * @return DateTime Дата.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }
}
