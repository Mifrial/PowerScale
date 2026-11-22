<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;

/**
 * HTTP-обработчик `bestiary.create`.
 */
final class CreateBestiaryCreatureAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryHttpService $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryHttpService $service,
    ) {
    }

    /**
     * Выполняет сценарий.
     *
     * @param CreateBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(CreateBestiaryCreatureInput $input): array
    {
        return $this->service->create($input);
    }
}
