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
    ) {
    }
}
