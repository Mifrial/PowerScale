<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\GetBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;

/**
 * HTTP-обработчик `bestiary.get`.
 */
final class GetBestiaryCreatureAction implements IActionHandler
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
     * @param GetBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если чтение запрещено или строки нет.
     */
    public function handle(GetBestiaryCreatureInput $input): array
    {
        return $this->service->get($input);
    }
}
