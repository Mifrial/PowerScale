<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryPackInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp;

/**
 * HTTP-обработчик `bestiary.createPack`.
 */
final class CreateBestiaryPackAction implements IActionHandler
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
     * @param CreateBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Пак.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(CreateBestiaryPackInput $input): array
    {
        return $this->service->create($input);
    }
}
