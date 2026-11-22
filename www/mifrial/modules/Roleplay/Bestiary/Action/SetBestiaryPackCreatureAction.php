<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\SetBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;

/**
 * HTTP-обработчик `bestiary.setPackCreature`.
 */
final class SetBestiaryPackCreatureAction implements IActionHandler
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
     * @param SetBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вхождение.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(SetBestiaryPackCreatureInput $input): array
    {
        return $this->service->setCreature($input);
    }
}
