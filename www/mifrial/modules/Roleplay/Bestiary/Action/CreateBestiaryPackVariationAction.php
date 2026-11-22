<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryPackVariationInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;

/**
 * HTTP-обработчик `bestiary.createPackVariation`.
 */
final class CreateBestiaryPackVariationAction implements IActionHandler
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
     * @param CreateBestiaryPackVariationInput $input JSON.
     *
     * @return array<string, mixed> Итог создания.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(CreateBestiaryPackVariationInput $input): array
    {
        return $this->service->createVariation($input);
    }
}
