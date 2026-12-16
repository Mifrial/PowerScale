<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Полная форма правки определения карты.
 */
final class CardDefinitionPatch
{
    /**
     * Создаёт DTO из полей входа.
     *
     * @param array<string, mixed> $values Поля входа.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Разбирает полную форму правки.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Patch.
     *
     * @throws CardInvalidException Если обязательное поле отсутствует или бито.
     */
    public static function fromNormalized(array $fields): self
    {
        if (
            !array_key_exists('form', $fields)
            || !array_key_exists('types', $fields)
            || !array_key_exists('name', $fields)
            || !array_key_exists('fields', $fields)
            || !array_key_exists('imageId', $fields)
        ) {
            throw new CardInvalidException('Card definition patch is invalid');
        }

        $imageId = $fields['imageId'];
        if (!is_array($fields['types']) || !is_string($fields['name']) || ($imageId !== null && !is_int($imageId))) {
            throw new CardInvalidException('Card definition patch is invalid');
        }

        return new self([
            'form' => $fields['form'],
            'types' => $fields['types'],
            'name' => $fields['name'],
            'fields' => $fields['fields'],
            'imageId' => $imageId,
            'imageDisplay' => $fields['imageDisplay'] ?? null,
            'startingCards' => $fields['startingCards'] ?? null,
            'startingCounters' => $fields['startingCounters'] ?? null,
            'requiredCards' => $fields['requiredCards'] ?? null,
            'deckable' => $fields['deckable'] ?? null,
        ]);
    }

    /**
     * Возвращает присутствующие поля.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(): array
    {
        return $this->values;
    }

    /**
     * Форма карты.
     *
     * @return mixed Сырое значение формы.
     */
    public function getForm(): mixed
    {
        return $this->values['form'] ?? null;
    }

    /**
     * Типы карты.
     *
     * @return array<int|string, mixed> Сырой список типов.
     */
    public function getTypes(): array
    {
        $value = $this->values['types'] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * Название.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        $value = $this->values['name'] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Сырые поля карты.
     *
     * @return mixed Значение fields.
     */
    public function getFields(): mixed
    {
        return $this->values['fields'] ?? null;
    }

    /**
     * Файл картинки.
     *
     * @return int|null Внутренний id или null.
     */
    public function getImageId(): ?int
    {
        $value = $this->values['imageId'] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * Сырые параметры показа картинки.
     *
     * @return mixed Значение imageDisplay.
     */
    public function getImageDisplay(): mixed
    {
        return $this->values['imageDisplay'] ?? null;
    }

    /**
     * Сырые стартовые карты комплекта.
     *
     * @return mixed Значение startingCards.
     */
    public function getStartingCards(): mixed
    {
        return $this->values['startingCards'] ?? null;
    }

    /**
     * Сырые стартовые жетоны.
     *
     * @return mixed Значение startingCounters.
     */
    public function getStartingCounters(): mixed
    {
        return $this->values['startingCounters'] ?? null;
    }

    /**
     * Сырые требуемые карты.
     *
     * @return mixed Значение requiredCards.
     */
    public function getRequiredCards(): mixed
    {
        return $this->values['requiredCards'] ?? null;
    }

    /**
     * Сырой флаг доступности в конструкторе колоды.
     *
     * @return mixed Значение deckable.
     */
    public function getDeckable(): mixed
    {
        return $this->values['deckable'] ?? null;
    }
}
