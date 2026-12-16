<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Enum\CardLinkKind;

/**
 * Прочитанная строка связи карт `card_link`.
 */
final class CardLinkRecord
{
    /**
     * Создаёт запись связи.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param int $parentInstanceId Родитель.
     * @param int $childInstanceId Потомок.
     * @param CardLinkKind $kind Вид связи.
     * @param int $position Позиция.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly int $parentInstanceId,
        private readonly int $childInstanceId,
        private readonly CardLinkKind $kind,
        private readonly int $position,
    ) {
    }

    /**
     * Собирает запись из строки.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $id = $fields['id'] ?? null;
        $tableId = $fields['table_id'] ?? null;
        $parentInstanceId = $fields['parent_instance_id'] ?? null;
        $childInstanceId = $fields['child_instance_id'] ?? null;
        $kindValue = $fields['kind'] ?? null;
        $kind = is_string($kindValue) ? CardLinkKind::tryFrom($kindValue) : null;
        $position = $fields['position'] ?? null;
        if (
            !is_int($id) || !is_int($tableId) || !is_int($parentInstanceId) || !is_int($childInstanceId)
            || !$kind instanceof CardLinkKind || !is_int($position)
        ) {
            throw new CardInvalidException('Card link row is invalid');
        }

        return new self($id, $tableId, $parentInstanceId, $childInstanceId, $kind, $position);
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
     * Стол.
     *
     * @return int Id стола.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Родительский экземпляр.
     *
     * @return int Id экземпляра.
     */
    public function getParentInstanceId(): int
    {
        return $this->parentInstanceId;
    }

    /**
     * Дочерний экземпляр.
     *
     * @return int Id экземпляра.
     */
    public function getChildInstanceId(): int
    {
        return $this->childInstanceId;
    }

    /**
     * Вид связи.
     *
     * @return CardLinkKind Вид.
     */
    public function getKind(): CardLinkKind
    {
        return $this->kind;
    }

    /**
     * Позиция.
     *
     * @return int Позиция.
     */
    public function getPosition(): int
    {
        return $this->position;
    }
}
