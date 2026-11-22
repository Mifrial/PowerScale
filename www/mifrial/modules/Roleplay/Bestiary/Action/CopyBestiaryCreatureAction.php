<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\CopyBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCopyHttp;

/**
 * HTTP-обработчик `bestiary.copyTo`.
 */
final class CopyBestiaryCreatureAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryCopyHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryCopyHttp $service,
    ) {
    }

    /**
     * Выполняет сценарий.
     *
     * @param CopyBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> creature, conflicts, choices.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(CopyBestiaryCreatureInput $input): array
    {
        return $this->service->copyTo($input);
    }
}
