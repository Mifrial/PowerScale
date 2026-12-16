<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Полная форма правки содержимого раздела справочника правил.
 */
final class CardGuideSectionPatch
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
     * Разбирает полную форму правки раздела.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Patch.
     *
     * @throws CardInvalidException Если обязательное поле отсутствует или неверно.
     */
    public static function fromNormalized(array $fields): self
    {
        if (
            !array_key_exists('title', $fields)
            || !array_key_exists('html', $fields)
            || !is_string($fields['title'])
            || !is_string($fields['html'])
        ) {
            throw new CardInvalidException('Card guide section patch is invalid');
        }

        return new self(['title' => $fields['title'], 'html' => $fields['html']]);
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
     * Заголовок раздела.
     *
     * @return string Заголовок.
     */
    public function getTitle(): string
    {
        $value = $this->values['title'] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * HTML-текст раздела.
     *
     * @return string HTML.
     */
    public function getHtml(): string
    {
        $value = $this->values['html'] ?? '';

        return is_string($value) ? $value : '';
    }
}
