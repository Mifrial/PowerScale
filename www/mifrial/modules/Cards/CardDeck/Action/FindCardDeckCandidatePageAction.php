<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\FindCardDeckCandidatePageInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичная страница кандидатов для секции колоды.
 */
final class FindCardDeckCandidatePageAction implements IActionHandler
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
     * Возвращает страницу кандидатов.
     *
     * @param FindCardDeckCandidatePageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Результат.
     */
    public function handle(FindCardDeckCandidatePageInput $input): array
    {
        return $this->cardDeckHttpService->findCandidates($input);
    }
}
