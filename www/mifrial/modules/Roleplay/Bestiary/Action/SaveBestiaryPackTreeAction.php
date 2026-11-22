<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\SaveBestiaryPackTreeInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp;

/**
 * HTTP-обработчик `bestiary.savePackTree`.
 */
final class SaveBestiaryPackTreeAction implements IActionHandler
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
     * @param SaveBestiaryPackTreeInput $input JSON.
     *
     * @return array<string, mixed> Разделы.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(SaveBestiaryPackTreeInput $input): array
    {
        return $this->service->saveTree($input);
    }
}
