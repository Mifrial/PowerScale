<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\GetCardSetInput;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичное чтение набора.
 */
final class GetCardSetAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardSetHttpService $cardSetHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetHttpService $cardSetHttpService,
    ) {
    }

    /**
     * Возвращает набор.
     *
     * @param GetCardSetInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(GetCardSetInput $input): array
    {
        return $this->cardSetHttpService->get($input);
    }
}
