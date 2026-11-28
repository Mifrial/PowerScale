<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры строки поля игровой сцены, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneBoardRecord;

/**
 * Прочитанная строка `game_scene_board`.
 */
final class GameSceneBoardRecord implements ISceneBoardRecord
{
    private const INVALID = 'Game scene board row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $sceneId Сцена.
     * @param int|null $sourceBoardId Исходное поле.
     * @param string $name Имя.
     * @param int $sortOrder Порядок.
     * @param int|null $baseFileId Подложка.
     * @param int|null $baseFileWidth Ширина подложки в пикселях.
     * @param int|null $baseFileHeight Высота подложки в пикселях.
     * @param int $boundWidth Логическая ширина в единицах сцены.
     * @param int $boundHeight Логическая высота в единицах сцены.
     * @param int $occupancyCell Размер клетки occupancy.
     * @param int $zQuantum Квант высоты.
     * @param int $gridStep Шаг визуальной сетки.
     * @param DateTime $createdAt Создано.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $sceneId,
        private readonly ?int $sourceBoardId,
        private readonly string $name,
        private readonly int $sortOrder,
        private readonly ?int $baseFileId,
        private readonly ?int $baseFileWidth,
        private readonly ?int $baseFileHeight,
        private readonly int $boundWidth,
        private readonly int $boundHeight,
        private readonly int $occupancyCell,
        private readonly int $zQuantum,
        private readonly int $gridStep,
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
            GameRowFields::nullableInt($fields, 'source_board_id', self::INVALID),
            GameRowFields::string($fields, 'name', self::INVALID),
            GameRowFields::int($fields, 'sort_order', self::INVALID),
            GameRowFields::nullableInt($fields, 'base_file_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'base_file_width', self::INVALID),
            GameRowFields::nullableInt($fields, 'base_file_height', self::INVALID),
            GameRowFields::int($fields, 'bound_width', self::INVALID),
            GameRowFields::int($fields, 'bound_height', self::INVALID),
            GameRowFields::int($fields, 'occupancy_cell', self::INVALID),
            GameRowFields::int($fields, 'z_quantum', self::INVALID),
            GameRowFields::int($fields, 'grid_step', self::INVALID),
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
     * Исходное поле.
     *
     * @return int|null Id или null.
     */
    public function getSourceBoardId(): ?int
    {
        return $this->sourceBoardId;
    }

    /**
     * Имя.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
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
     * Подложка.
     *
     * @return int|null Id файла или null.
     */
    public function getBaseFileId(): ?int
    {
        return $this->baseFileId;
    }

    /**
     * Ширина подложки.
     *
     * @return int|null Пиксели или null.
     */
    public function getBaseFileWidth(): ?int
    {
        return $this->baseFileWidth;
    }

    /**
     * Высота подложки.
     *
     * @return int|null Пиксели или null.
     */
    public function getBaseFileHeight(): ?int
    {
        return $this->baseFileHeight;
    }

    /**
     * Логическая ширина.
     *
     * @return int Единицы сцены.
     */
    public function getBoundWidth(): int
    {
        return $this->boundWidth;
    }

    /**
     * Логическая высота.
     *
     * @return int Единицы сцены.
     */
    public function getBoundHeight(): int
    {
        return $this->boundHeight;
    }

    /**
     * Клетка occupancy.
     *
     * @return int Единицы сцены.
     */
    public function getOccupancyCell(): int
    {
        return $this->occupancyCell;
    }

    /**
     * Квант высоты.
     *
     * @return int Единицы сцены.
     */
    public function getZQuantum(): int
    {
        return $this->zQuantum;
    }

    /**
     * Шаг сетки.
     *
     * @return int Единицы сцены; 0 — выключена.
     */
    public function getGridStep(): int
    {
        return $this->gridStep;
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
