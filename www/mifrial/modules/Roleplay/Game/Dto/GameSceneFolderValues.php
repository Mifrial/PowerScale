<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский узел дерева: каждое поле — отдельное значение входа, а не зависимость.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Значения одного узла дерева папок сцен из входа.
 */
final class GameSceneFolderValues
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
    ) {
    }

    /**
     * Узел из плоского входа action'а (camelCase или snake_case).
     *
     * @param mixed $row Строка входа.
     *
     * @return self Узел.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public static function fromInput(mixed $row): self
    {
        if (!is_array($row)) {
            throw new GameInvalidException('Scene folder row is invalid');
        }

        return new self(
            self::requiredText($row, 'code'),
            self::requiredText($row, 'name'),
            self::text($row, 'description'),
            self::text($row, 'parentCode', 'parent_code'),
            self::sortOrder($row),
            self::text($row, 'icon'),
        );
    }

    /**
     * Колонки вставки.
     *
     * @param int $gameId Игра.
     *
     * @return array<string, mixed> Колонки.
     */
    public function toRow(int $gameId): array
    {
        return [
            'game_id' => $gameId,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'parent_code' => $this->parentCode,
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
     * @throws GameInvalidException Если значение не строка или пустое.
     */
    private static function requiredText(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new GameInvalidException('Scene folder code and name are required');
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
     * @throws GameInvalidException Если значение не строка.
     */
    private static function text(array $row, string $key, string $legacyKey = ''): string
    {
        $value = $row[$key] ?? ($legacyKey === '' ? null : ($row[$legacyKey] ?? null));
        if ($value === null) {
            return '';
        }

        if (!is_string($value)) {
            throw new GameInvalidException('Scene folder fields are invalid');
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
     * @throws GameInvalidException Если значение не int.
     */
    private static function sortOrder(array $row): int
    {
        $value = $row['sortOrder'] ?? ($row['sort_order'] ?? 0);
        if (!is_int($value)) {
            throw new GameInvalidException('Scene folder fields are invalid');
        }

        return $value;
    }
}
