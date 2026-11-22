<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\RemoveBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;

/**
 * HTTP-обработчик `bestiary.removePackCreature`.
 */
final class RemoveBestiaryPackCreatureAction implements IActionHandler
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
     * @param RemoveBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(RemoveBestiaryPackCreatureInput $input): array
    {
        return $this->service->removeCreature($input);
    }
}
