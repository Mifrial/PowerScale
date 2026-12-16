<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичной страницы наборов карт.
 */
final class FindCardSetPageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string|null $q Поиск.
     * @param string|null $ruleset Система.
     * @param int|null $ownerId Владелец.
     * @param int $limit Размер.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?string $ruleset = null,
        public readonly ?int $ownerId = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
    }
}
