<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\UpdateBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;

/**
 * HTTP-обработчик `bestiary.update`.
 */
final class UpdateBestiaryCreatureAction implements IActionHandler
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
     * @param UpdateBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если запись запрещена или версия устарела.
     */
    public function handle(UpdateBestiaryCreatureInput $input): array
    {
        return $this->service->update($input);
    }
}
