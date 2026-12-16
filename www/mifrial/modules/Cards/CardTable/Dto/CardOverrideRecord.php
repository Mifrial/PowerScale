<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка оверрайда `card_override`.
 */
final class CardOverrideRecord
{
    /**
     * Создаёт запись оверрайда.
     *
     * @param int $id Id.
     * @param int $instanceId Экземпляр.
     * @param string $field Код поля.
     * @param mixed $value Значение.
     * @param string $until Подпись срока.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $instanceId,
        private readonly string $field,
        private readonly mixed $value,
        private readonly string $until,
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
        $instanceId = $fields['instance_id'] ?? null;
        $field = $fields['field'] ?? null;
        $value = $fields['value'] ?? null;
        $until = $fields['until'] ?? null;
        if (
            !is_int($id) || !is_int($instanceId) || !is_string($field)
            || $value === null || is_object($value) || !is_string($until)
        ) {
            throw new CardInvalidException('Card override row is invalid');
        }

        return new self($id, $instanceId, $field, $value, $until);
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
     * Экземпляр.
     *
     * @return int Id экземпляра.
     */
    public function getInstanceId(): int
    {
        return $this->instanceId;
    }

    /**
     * Код поля.
     *
     * @return string Код.
     */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * Значение.
     *
     * @return mixed Значение.
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * Подпись срока.
     *
     * @return string Подпись.
     */
    public function getUntil(): string
    {
        return $this->until;
    }
}
