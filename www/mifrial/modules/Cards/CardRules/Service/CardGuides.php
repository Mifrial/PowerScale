<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;
use Mifrial\Cards\CardRules\Repository\CardGuideSectionRepository;

/**
 * Публичный сценарий чтения справочника правил игр.
 */
final class CardGuides implements ICardGuides
{
    /**
     * Создаёт сервис.
     *
     * @param CardGuideSectionRepository $sectionRepository Разделы.
     * @param CardGuideRules $guideRules Правила и проверка системы.
     *
     * @return void
     */
    public function __construct(
        private readonly CardGuideSectionRepository $sectionRepository,
        private readonly CardGuideRules $guideRules,
    ) {
    }

    /**
     * Возвращает активные разделы системы в порядке position, id.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return array<int, CardGuideSectionRecord> Разделы.
     */
    public function getSections(string $ruleset): array
    {
        $code = $this->guideRules->normalizeRuleset($ruleset);

        return $this->sectionRepository->findByRuleset($code, false);
    }
}
