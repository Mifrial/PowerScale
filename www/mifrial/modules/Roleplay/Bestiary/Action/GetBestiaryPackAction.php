<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\GetBestiaryPackInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp;

/**
 * HTTP-обработчик `bestiary.getPack`.
 */
final class GetBestiaryPackAction implements IActionHandler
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
     * @param GetBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Вид пака.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(GetBestiaryPackInput $input): array
    {
        return $this->service->get($input);
    }
}
