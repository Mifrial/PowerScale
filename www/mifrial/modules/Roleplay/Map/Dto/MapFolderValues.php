<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Значения одного узла дерева папок из входа action'а.
 */
final class MapFolderValues
{
    /**
     * Собирает узел.
     *
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $parentCode Родитель или '' для корня.
     * @param int $sortOrder Порядок.
     * @param string $icon Иконка.
     * @param string $visibility Видимость: public или private.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $description,
        public readonly string $parentCode,
        public readonly int $sortOrder,
        public readonly string $icon,
        public readonly string $visibility = 'public',
    ) {
    }

    /**
     * Узел из плоского входа action'а (camelCase или snake_case).
     *
     * @param mixed $row Строка входа.
     *
     * @return self Узел.
     *
     * @throws MapInvalidException Если строка битая.
     */
    public static function fromInput(mixed $row): self
    {
        if (!is_array($row)) {
            throw new MapInvalidException('Map folder row is invalid');
        }

        return new self(
            self::requiredText($row, 'code'),
            self::requiredText($row, 'name'),
            self::text($row, 'description'),
            self::text($row, 'parentCode', 'parent_code'),
            self::sortOrder($row),
            self::text($row, 'icon'),
            self::visibility($row),
        );
    }

    /**
     * Колонки вставки.
     *
     * @param int $ownerId Владелец библиотеки.
     *
     * @return array<string, mixed> Колонки.
     */
    public function toRow(int $ownerId): array
    {
        return [
            'owner_id' => $ownerId,
            'code' => $this->code,
            'parent_code' => $this->parentCode,
            'name' => $this->name,
            'description' => $this->description,
            'visibility' => $this->visibility,
            'sort_order' => $this->sortOrder,
            'icon' => $this->icon,
        ];
    }

    /**
     * Обязательная непустая строка входа.
     *
     * @param array<mixed> $row Строка входа.
     * @param string $key Ключ.
     *
     * @return string Значение.
     *
     * @throws MapInvalidException Если значение не строка или пустое.
     */
    private static function requiredText(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new MapInvalidException('Map folder code and name are required');
        }

        return $value;
    }

    /**
     * Необязательная строка входа (camelCase или snake_case).
     *
     * @param array<mixed> $row Строка входа.
     * @param string $key Ключ camelCase.
     * @param string $legacyKey Ключ snake_case.
     *
     * @return string Значение или ''.
     *
     * @throws MapInvalidException Если значение не строка.
     */
    private static function text(array $row, string $key, string $legacyKey = ''): string
    {
        $value = $row[$key] ?? ($legacyKey === '' ? null : ($row[$legacyKey] ?? null));
        if ($value === null) {
            return '';
        }

        if (!is_string($value)) {
            throw new MapInvalidException('Map folder fields are invalid');
        }

        return $value;
    }

    /**
     * Порядок узла из входа.
     *
     * @param array<mixed> $row Строка входа.
     *
     * @return int Порядок.
     *
     * @throws MapInvalidException Если значение не int.
     */
    private static function sortOrder(array $row): int
    {
        $value = $row['sortOrder'] ?? ($row['sort_order'] ?? 0);
        if (!is_int($value)) {
            throw new MapInvalidException('Map folder sort order is invalid');
        }

        return $value;
    }

    /**
     * Видимость узла из входа.
     *
     * @param array<mixed> $row Строка входа.
     *
     * @return string public|private.
     *
     * @throws MapInvalidException Если значение иное.
     */
    private static function visibility(array $row): string
    {
        $value = $row['visibility'] ?? 'public';
        if (!is_string($value) || !in_array($value, ['public', 'private'], true)) {
            throw new MapInvalidException('Map folder visibility is invalid');
        }

        return $value;
    }
}
