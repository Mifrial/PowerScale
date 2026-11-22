<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\SetBestiaryPackVariationActiveInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;

/**
 * HTTP-обработчик `bestiary.setPackActiveVariation`.
 */
final class SetBestiaryPackVariationActiveAction implements IActionHandler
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
     * @param SetBestiaryPackVariationActiveInput $input JSON.
     *
     * @return array<string, mixed> Вариация.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(SetBestiaryPackVariationActiveInput $input): array
    {
        return $this->service->setVariationActive($input);
    }
}
