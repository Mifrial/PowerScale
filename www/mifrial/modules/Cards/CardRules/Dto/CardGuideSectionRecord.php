<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Прочитанная строка раздела справочника правил `card_guide_section`.
 */
final class CardGuideSectionRecord
{
    /**
     * Создаёт запись.
     *
     * @param int $id Идентификатор.
     * @param string $ruleset Код системы правил.
     * @param int $position Порядок раздела.
     * @param string $title Заголовок.
     * @param string $html HTML-текст.
     * @param bool $active Активность раздела.
     * @param DateTime $createdAt Создан.
     * @param DateTime $updatedAt Изменён.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly string $ruleset,
        private readonly int $position,
        private readonly string $title,
        private readonly string $html,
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
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $id = $fields['id'] ?? null;
        $ruleset = $fields['ruleset'] ?? null;
        $position = $fields['position'] ?? null;
        $title = $fields['title'] ?? null;
        $html = $fields['html'] ?? null;
        $active = $fields['active'] ?? null;
        $createdAt = $fields['created_at'] ?? null;
        $updatedAt = $fields['updated_at'] ?? null;
        if (
            !is_int($id)
            || !is_string($ruleset)
            || !is_int($position)
            || !is_string($title)
            || !is_string($html)
            || !is_bool($active)
            || !$createdAt instanceof DateTime
            || !$updatedAt instanceof DateTime
        ) {
            throw new CardInvalidException('Card guide section row is invalid');
        }

        return new self($id, $ruleset, $position, $title, $html, $active, $createdAt, $updatedAt);
    }

    /**
     * Идентификатор раздела.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return $this->ruleset;
    }

    /**
     * Порядок раздела.
     *
     * @return int Позиция.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Заголовок раздела.
     *
     * @return string Заголовок.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * HTML-текст раздела.
     *
     * @return string HTML.
     */
    public function getHtml(): string
    {
        return $this->html;
    }

    /**
     * Активность раздела.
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
}
