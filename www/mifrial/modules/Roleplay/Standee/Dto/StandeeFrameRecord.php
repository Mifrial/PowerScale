<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

use Mifrial\Roleplay\Standee\Value\StandeeRowFields;

/**
 * Прочитанная строка `standee_pack_frame`.
 */
final class StandeeFrameRecord
{
    private const INVALID = 'Standee frame row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Кадр.
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param int $assetId Ассет.
     * @param int|null $offsetX Свой сдвиг.
     * @param int|null $offsetY Свой сдвиг.
     * @param int|null $scale Свой масштаб.
     * @param array<string, mixed> $meta Данные сборки.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $packId,
        private readonly string $view,
        private readonly int $assetId,
        private readonly ?int $offsetX,
        private readonly ?int $offsetY,
        private readonly ?int $scale,
        private readonly array $meta,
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
            StandeeRowFields::int($fields, 'pack_id', self::INVALID),
            StandeeRowFields::string($fields, 'view', self::INVALID),
            StandeeRowFields::int($fields, 'asset_id', self::INVALID),
            StandeeRowFields::nullableInt($fields, 'offset_x', self::INVALID),
            StandeeRowFields::nullableInt($fields, 'offset_y', self::INVALID),
            StandeeRowFields::nullableInt($fields, 'scale', self::INVALID),
            StandeeRowFields::optionalArray($fields, 'meta', self::INVALID),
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
     * Набор.
     *
     * @return int Id набора.
     */
    public function getPackId(): int
    {
        return $this->packId;
    }

    /**
     * Вид.
     *
     * @return string Вид.
     */
    public function getView(): string
    {
        return $this->view;
    }

    /**
     * Ассет.
     *
     * @return int Id ассета.
     */
    public function getAssetId(): int
    {
        return $this->assetId;
    }

    /**
     * Свой сдвиг по X.
     *
     * @return int|null Пиксели или null.
     */
    public function getOffsetX(): ?int
    {
        return $this->offsetX;
    }

    /**
     * Свой сдвиг по Y.
     *
     * @return int|null Пиксели или null.
     */
    public function getOffsetY(): ?int
    {
        return $this->offsetY;
    }

    /**
     * Свой масштаб.
     *
     * @return int|null Проценты или null.
     */
    public function getScale(): ?int
    {
        return $this->scale;
    }

    /**
     * Данные сборки.
     *
     * @return array<string, mixed> Мета.
     */
    public function getMeta(): array
    {
        return $this->meta;
    }
}
