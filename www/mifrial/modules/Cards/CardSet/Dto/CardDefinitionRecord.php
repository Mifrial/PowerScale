<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Прочитанная строка определения карты `card_definition`.
 */
final class CardDefinitionRecord
{
    /**
     * Создаёт запись.
     *
     * @param int $id Идентификатор.
     * @param int $setId Набор.
     * @param CardForm $form Форма карты.
     * @param array<int, string> $types Типы карты.
     * @param string $name Название.
     * @param array<string, mixed> $fields Поля.
     * @param int|null $imageId Файл обложки/картинки.
     * @param bool $active Активность.
     * @param DateTime $createdAt Создан.
     * @param DateTime $updatedAt Изменён.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $setId,
        private readonly CardForm $form,
        private readonly array $types,
        private readonly string $name,
        private readonly array $fields,
        private readonly ?int $imageId,
        private readonly bool $active,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка неполная или битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $formValue = $fields['form'] ?? null;
        $form = is_string($formValue) ? CardForm::tryFrom($formValue) : null;
        $id = $fields['id'] ?? null;
        $setId = $fields['set_id'] ?? null;
        $types = self::typesValue($fields['types'] ?? null);
        $name = $fields['name'] ?? null;
        $fieldMap = self::fieldMap($fields['fields'] ?? null);
        $imageId = $fields['image_id'] ?? null;
        $active = $fields['active'] ?? null;
        $createdAt = $fields['created_at'] ?? null;
        $updatedAt = $fields['updated_at'] ?? null;
        if (
            !is_int($id)
            || !is_int($setId)
            || !$form instanceof CardForm
            || $types === null
            || !is_string($name)
            || $fieldMap === null
            || ($imageId !== null && !is_int($imageId))
            || !is_bool($active)
            || !$createdAt instanceof DateTime
            || !$updatedAt instanceof DateTime
        ) {
            throw new CardInvalidException('Card definition row is invalid');
        }

        return new self($id, $setId, $form, $types, $name, $fieldMap, $imageId, $active, $createdAt, $updatedAt);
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
     * Набор.
     *
     * @return int Id набора.
     */
    public function getSetId(): int
    {
        return $this->setId;
    }

    /**
     * Форма карты.
     *
     * @return CardForm Форма.
     */
    public function getForm(): CardForm
    {
        return $this->form;
    }

    /**
     * Типы карты.
     *
     * @return array<int, string> Коды типов.
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * Название.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Поля карты.
     *
     * @return array<string, mixed> Карта полей.
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Файл картинки/обложки.
     *
     * @return int|null Внутренний id файла или null.
     */
    public function getImageId(): ?int
    {
        return $this->imageId;
    }

    /**
     * Активность.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Момент создания.
     *
     * @return DateTime Время.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Момент изменения.
     *
     * @return DateTime Время.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    /**
     * Проверяет список типов.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<int, string>|null Список или null.
     */
    private static function typesValue(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }

        foreach ($value as $typeCode) {
            if (!is_string($typeCode)) {
                return null;
            }
        }

        return $value;
    }

    /**
     * Проверяет карту полей.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<string, mixed>|null Карта или null.
     */
    private static function fieldMap(mixed $value): ?array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            return null;
        }

        foreach (array_keys($value) as $fieldCode) {
            if (!is_string($fieldCode)) {
                return null;
            }
        }

        return $value;
    }
}
