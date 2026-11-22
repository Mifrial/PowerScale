<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;

/**
 * HTTP-обработчик `bestiary.findPage`.
 */
final class FindBestiaryCreaturePageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryHttpService $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryHttpService $service,
    ) {
    }

    /**
     * Выполняет сценарий.
     *
     * @param FindBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если актора нет или фильтр недопустим.
     */
    public function handle(FindBestiaryCreatureInput $input): array
    {
        return $this->service->findPage($input);
    }
}
