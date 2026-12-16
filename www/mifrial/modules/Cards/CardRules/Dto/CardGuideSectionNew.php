<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля нового раздела справочника правил.
 */
final class CardGuideSectionNew
{
    /**
     * Создаёт DTO из полей входа.
     *
     * @param array<string, mixed> $values Нормализованные поля.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Разбирает поля создания раздела.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Раздел.
     *
     * @throws CardInvalidException Если обязательное поле отсутствует или неверно.
     */
    public static function fromNormalized(array $fields): self
    {
        $ruleset = $fields['ruleset'] ?? null;
        $title = $fields['title'] ?? null;
        $html = $fields['html'] ?? null;
        if (!is_string($ruleset) || !is_string($title) || !is_string($html)) {
            throw new CardInvalidException('Card guide section input is invalid');
        }

        $position = $fields['position'] ?? null;
        if ($position !== null && !is_int($position)) {
            throw new CardInvalidException('Card guide section input is invalid', null, ['field' => 'position']);
        }

        return new self([
            'ruleset' => $ruleset,
            'title' => $title,
            'html' => $html,
            'position' => $position,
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
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        $value = $this->values['ruleset'] ?? '';

        return is_string($value) ? $value : '';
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

    /**
     * Явная позиция раздела или null.
     *
     * @return int|null Позиция.
     */
    public function getPosition(): ?int
    {
        $value = $this->values['position'] ?? null;

        return is_int($value) ? $value : null;
    }
}
