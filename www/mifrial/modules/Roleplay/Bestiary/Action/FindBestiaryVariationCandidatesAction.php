<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryVariationCandidatesInput;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackPickerHttp;

/**
 * HTTP-обработчик `bestiary.findVariationCandidates`.
 */
final class FindBestiaryVariationCandidatesAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param BestiaryPackPickerHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackPickerHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param FindBestiaryVariationCandidatesInput $input JSON.
     *
     * @return array<string, mixed> `items`.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function handle(FindBestiaryVariationCandidatesInput $input): array
    {
        return $this->service->findCandidates($input);
    }
}
