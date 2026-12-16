<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\FindCardDeckPageInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичная страница колод.
 */
final class FindCardDeckPageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardDeckHttpService $cardDeckHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDeckHttpService $cardDeckHttpService,
    ) {
    }

    /**
     * Возвращает результат действия.
     *
     * @param FindCardDeckPageInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(FindCardDeckPageInput $input): array
    {
        return $this->cardDeckHttpService->findPage($input);
    }
}
