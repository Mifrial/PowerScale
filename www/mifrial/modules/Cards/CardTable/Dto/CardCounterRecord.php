<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;

/**
 * Прочитанная строка счётчика `card_counter`.
 */
final class CardCounterRecord
{
    /**
     * Создаёт запись счётчика.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param CounterTargetType $targetType Вид цели.
     * @param int $targetId Id цели.
     * @param string $type Тип счётчика.
     * @param int $count Число.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly CounterTargetType $targetType,
        private readonly int $targetId,
        private readonly string $type,
        private readonly int $count,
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
        $targetTypeValue = $fields['target_type'] ?? null;
        $targetType = is_string($targetTypeValue) ? CounterTargetType::tryFrom($targetTypeValue) : null;
        $targetId = $fields['target_id'] ?? null;
        $type = $fields['type'] ?? null;
        $count = $fields['count'] ?? null;
        if (
            !is_int($id) || !is_int($tableId) || !$targetType instanceof CounterTargetType
            || !is_int($targetId) || !is_string($type) || !is_int($count)
        ) {
            throw new CardInvalidException('Card counter row is invalid');
        }

        return new self($id, $tableId, $targetType, $targetId, $type, $count);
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
     * Вид цели.
     *
     * @return CounterTargetType Вид.
     */
    public function getTargetType(): CounterTargetType
    {
        return $this->targetType;
    }

    /**
     * Id цели.
     *
     * @return int Id.
     */
    public function getTargetId(): int
    {
        return $this->targetId;
    }

    /**
     * Тип счётчика.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Число.
     *
     * @return int Число.
     */
    public function getCount(): int
    {
        return $this->count;
    }
}
