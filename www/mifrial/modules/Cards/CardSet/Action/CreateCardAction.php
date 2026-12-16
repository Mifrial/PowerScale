<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\CreateCardDefinitionInput;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Создание определения карты.
 */
final class CreateCardAction implements IActionHandler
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
     * @param CreateCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CreateCardDefinitionInput $input): array
    {
        return $this->cardDefinitionHttpService->create($input);
    }
}
