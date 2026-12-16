<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\CardRules\Dto\Action\ListCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;

/**
 * Публичные HTTP-сценарии справочника правил игр.
 */
final class CardGuideHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param ICardGuides $cardGuides Публичный порт правил.
     * @param CardGuideViewAssembler $viewAssembler Сборка JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardGuides $cardGuides,
        private readonly CardGuideViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Возвращает активные разделы системы.
     *
     * @param ListCardGuideSectionsInput $input JSON.
     *
     * @return array<int, array<string, mixed>> JSON-список.
     */
    public function getSections(ListCardGuideSectionsInput $input): array
    {
        $views = [];
        foreach ($this->cardGuides->getSections($input->ruleset) as $record) {
            $views[] = $this->viewAssembler->assemble($record);
        }

        return $views;
    }
}
