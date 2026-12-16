<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход создания определения карты.
 */
final class CreateCardDefinitionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $setId Набор.
     * @param mixed $form Форма карты.
     * @param array<int|string, mixed> $types Типы карты.
     * @param string $name Название.
     * @param mixed $fields JSON-объект полей.
     * @param int|null $imageId Файл картинки.
     * @param mixed $imageDisplay Параметры показа картинки.
     * @param mixed $startingCards Стартовые карты комплекта.
     * @param mixed $startingCounters Стартовые жетоны.
     * @param mixed $requiredCards Требуемые карты.
     * @param mixed $deckable Доступность в конструкторе колоды.
     *
     * @return void
     */
    public function __construct(
        public readonly int $setId,
        public readonly mixed $form,
        public readonly array $types,
        public readonly string $name,
        public readonly mixed $fields,
        public readonly ?int $imageId = null,
        public readonly mixed $imageDisplay = null,
        public readonly mixed $startingCards = null,
        public readonly mixed $startingCounters = null,
        public readonly mixed $requiredCards = null,
        public readonly mixed $deckable = null,
    ) {
    }
}
