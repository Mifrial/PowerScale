<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход полной правки определения карты.
 */
final class UpdateCardDefinitionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Определение.
     * @param mixed $form Форма карты.
     * @param array<int|string, mixed> $types Типы карты.
     * @param string $name Название.
     * @param mixed $fields JSON-объект полей.
     * @param int|null $imageId Файл картинки или null.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly mixed $form,
        public readonly array $types,
        public readonly string $name,
        public readonly mixed $fields,
        public readonly ?int $imageId,
    ) {
    }
}
