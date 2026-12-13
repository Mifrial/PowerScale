<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Standee\Value\StandeeRowFields;

/**
 * Прочитанная строка `standee_pack`.
 */
final class StandeePackRecord
{
    private const INVALID = 'Standee pack row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Набор.
     * @param string $code Стабильный код.
     * @param string $title Название.
     * @param int $sortOrder Порядок.
     * @param bool $isActive Можно рисовать.
     * @param bool $isListed Показывать в выборе.
     * @param int $canvasWidth Ширина холста.
     * @param int $canvasHeight Высота холста.
     * @param int $anchorX Якорь по X.
     * @param int $anchorY Якорь по Y.
     * @param int $designHeight Высота спрайта.
     * @param int $offsetX Сдвиг набора.
     * @param int $offsetY Сдвиг набора.
     * @param int $scale Масштаб, проценты.
     * @param DateTime $createdAt Создан.
     * @param DateTime $updatedAt Обновлён.
     * @param int|null $updatedBy Автор правки.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly string $code,
        private readonly string $title,
        private readonly int $sortOrder,
        private readonly bool $isActive,
        private readonly bool $isListed,
        private readonly int $canvasWidth,
        private readonly int $canvasHeight,
        private readonly int $anchorX,
        private readonly int $anchorY,
        private readonly int $designHeight,
        private readonly int $offsetX,
        private readonly int $offsetY,
        private readonly int $scale,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
        private readonly ?int $updatedBy,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Запись.
     *
     * @throws \Mifrial\Roleplay\Standee\Exception\StandeeInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            StandeeRowFields::int($fields, 'id', self::INVALID),
            StandeeRowFields::string($fields, 'code', self::INVALID),
            StandeeRowFields::string($fields, 'title', self::INVALID),
            StandeeRowFields::int($fields, 'sort_order', self::INVALID),
            StandeeRowFields::bool($fields, 'is_active', self::INVALID),
            StandeeRowFields::bool($fields, 'is_listed', self::INVALID),
            StandeeRowFields::int($fields, 'canvas_width', self::INVALID),
            StandeeRowFields::int($fields, 'canvas_height', self::INVALID),
            StandeeRowFields::int($fields, 'anchor_x', self::INVALID),
            StandeeRowFields::int($fields, 'anchor_y', self::INVALID),
            StandeeRowFields::int($fields, 'design_height', self::INVALID),
            StandeeRowFields::int($fields, 'offset_x', self::INVALID),
            StandeeRowFields::int($fields, 'offset_y', self::INVALID),
            StandeeRowFields::int($fields, 'scale', self::INVALID),
            StandeeRowFields::dateTime($fields, 'created_at', self::INVALID),
            StandeeRowFields::dateTime($fields, 'updated_at', self::INVALID),
            StandeeRowFields::nullableInt($fields, 'updated_by', self::INVALID),
        );
    }

    /**
     * Id.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Код.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Название.
     *
     * @return string Название.
     */
    public function getTitle(): string
    {
        return $this->title;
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
     * Можно рисовать.
     *
     * @return bool Флаг.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * Показывать в выборе.
     *
     * @return bool Флаг.
     */
    public function isListed(): bool
    {
        return $this->isListed;
    }

    /**
     * Ширина холста.
     *
     * @return int Пиксели.
     */
    public function getCanvasWidth(): int
    {
        return $this->canvasWidth;
    }

    /**
     * Высота холста.
     *
     * @return int Пиксели.
     */
    public function getCanvasHeight(): int
    {
        return $this->canvasHeight;
    }

    /**
     * Якорь по X.
     *
     * @return int Пиксели.
     */
    public function getAnchorX(): int
    {
        return $this->anchorX;
    }

    /**
     * Якорь по Y.
     *
     * @return int Пиксели.
     */
    public function getAnchorY(): int
    {
        return $this->anchorY;
    }

    /**
     * Высота спрайта.
     *
     * @return int Пиксели.
     */
    public function getDesignHeight(): int
    {
        return $this->designHeight;
    }

    /**
     * Сдвиг по X.
     *
     * @return int Пиксели.
     */
    public function getOffsetX(): int
    {
        return $this->offsetX;
    }

    /**
     * Сдвиг по Y.
     *
     * @return int Пиксели.
     */
    public function getOffsetY(): int
    {
        return $this->offsetY;
    }

    /**
     * Масштаб.
     *
     * @return int Проценты.
     */
    public function getScale(): int
    {
        return $this->scale;
    }

    /**
     * Создан.
     *
     * @return DateTime Момент.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Обновлён.
     *
     * @return DateTime Момент.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    /**
     * Автор правки.
     *
     * @return int|null Id или null.
     */
    public function getUpdatedBy(): ?int
    {
        return $this->updatedBy;
    }
}
