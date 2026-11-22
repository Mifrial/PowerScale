<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryPackPageInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp;

/**
 * HTTP-обработчик `bestiary.findPackPage`.
 */
final class FindBestiaryPackPageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryPackHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param FindBestiaryPackPageInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(FindBestiaryPackPageInput $input): array
    {
        return $this->service->findPage($input);
    }
}
