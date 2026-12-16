<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\UpdateCardDefinitionInput;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Правка определения карты.
 */
final class UpdateCardAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardDefinitionHttpService $cardDefinitionHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDefinitionHttpService $cardDefinitionHttpService,
    ) {
    }

    /**
     * Возвращает определение карты.
     *
     * @param UpdateCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UpdateCardDefinitionInput $input): array
    {
        return $this->cardDefinitionHttpService->update($input);
    }
}
