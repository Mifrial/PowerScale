<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\PublishBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;

/**
 * HTTP-обработчик `bestiary.publish`.
 */
final class PublishBestiaryCreatureAction implements IActionHandler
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
     * @param PublishBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид новой строки.
     *
     * @throws ActionException Если цель или права недопустимы.
     */
    public function handle(PublishBestiaryCreatureInput $input): array
    {
        return $this->service->publish($input);
    }
}
