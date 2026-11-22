<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\MoveBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;

/**
 * HTTP-обработчик `bestiary.movePackCreature`.
 */
final class MoveBestiaryPackCreatureAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryPackVariationHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackVariationHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param MoveBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вхождение.
     *
     * @throws ActionException Если вход, раздел или права недопустимы.
     */
    public function handle(MoveBestiaryPackCreatureInput $input): array
    {
        return $this->service->moveCreature($input);
    }
}
