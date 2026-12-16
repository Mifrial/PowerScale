<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\GetCardDefinitionInput;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичное чтение определения карты.
 */
final class GetCardAction implements IActionHandler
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
     * @param GetCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(GetCardDefinitionInput $input): array
    {
        return $this->cardDefinitionHttpService->get($input);
    }
}
