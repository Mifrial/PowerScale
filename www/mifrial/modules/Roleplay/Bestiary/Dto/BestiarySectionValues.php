<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Значения одного узла дерева разделов пака из входа.
 */
final class BestiarySectionValues
{
    /**
     * Собирает узел.
     *
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string|null $parentCode Родитель.
     * @param int $sortOrder Порядок.
     * @param string $icon Иконка.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $description,
        public readonly ?string $parentCode,
        public readonly int $sortOrder,
        public readonly string $icon,
    ) {
    }

    /**
     * Узел из плоского входа action'а (camelCase или snake_case).
     *
     * @param mixed $row Строка входа.
     *
     * @return self Узел.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public static function fromInput(mixed $row): self
    {
        if (!is_array($row)) {
            throw new BestiaryInvalidException('Pack section row is invalid');
        }

        $code = $row['code'] ?? null;
        $name = $row['name'] ?? null;
        if (!is_string($code) || $code === '' || !is_string($name) || $name === '') {
            throw new BestiaryInvalidException('Pack section code and name are required');
        }

        $parentCode = $row['parentCode'] ?? ($row['parent_code'] ?? null);
        $sortOrder = $row['sortOrder'] ?? ($row['sort_order'] ?? 0);
        $description = $row['description'] ?? '';
        $icon = $row['icon'] ?? '';
        if (
            ($parentCode !== null && !is_string($parentCode))
            || !is_int($sortOrder)
            || !is_string($description)
            || !is_string($icon)
        ) {
            throw new BestiaryInvalidException('Pack section fields are invalid');
        }

        return new self($code, $name, $description, $parentCode, $sortOrder, $icon);
    }

    /**
     * Колонки вставки.
     *
     * @param int $packId Пак.
     * @param DateTime $now Время записи.
     *
     * @return array<string, mixed> Колонки.
     */
    public function toRow(int $packId, DateTime $now): array
    {
        return [
            'pack_id' => $packId,
            'updated_at' => $now,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'parent_code' => $this->parentCode,
            'sort_order' => $this->sortOrder,
            'icon' => $this->icon,
        ];
    }
}
