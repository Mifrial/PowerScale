<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryPackCreaturesInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackPickerHttp;

/**
 * HTTP-обработчик `bestiary.findPackCreatures`.
 */
final class FindBestiaryPackCreaturesAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryPackPickerHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackPickerHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param FindBestiaryPackCreaturesInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(FindBestiaryPackCreaturesInput $input): array
    {
        return $this->service->findForVariations($input);
    }
}
