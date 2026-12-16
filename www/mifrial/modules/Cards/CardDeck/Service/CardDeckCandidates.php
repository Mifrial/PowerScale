<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Dto\ManifestDeckSection;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardDeck\Dto\CardDeckCandidateQuery;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;

/**
 * Подбирает карты, допустимые в секцию колоды по манифесту.
 */
final class CardDeckCandidates
{
    /**
     * Создаёт подбор кандидатов.
     *
     * @param CardDeckRules $deckRules Правила колоды.
     * @param ICardDefinitions $cardDefinitions Определения карт.
     * @param ICardSets $cardSets Наборы.
     * @param ICardDefinitionViews $definitionViews JSON-виды определений.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDeckRules $deckRules,
        private readonly ICardDefinitions $cardDefinitions,
        private readonly ICardSets $cardSets,
        private readonly ICardDefinitionViews $definitionViews,
    ) {
    }

    /**
     * Страница кандидатов колоды по фильтру и секции.
     *
     * @param CardDeckCandidateQuery $query Фильтр.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     *
     * @throws CardInvalidException Если карта или секция недопустимы.
     */
    public function findPage(CardDeckCandidateQuery $query): array
    {
        $context = $this->deckRules->resolveCandidateSection(
            $query->ruleset,
            $query->mode,
            $query->sectionCode,
        );
        if ($query->setId !== null) {
            $this->cardSets->getSet($query->setId);
        }

        $present = [];
        foreach ($query->presentDefinitionIds as $definitionId) {
            $present[$definitionId] = true;
        }

        $matched = [];
        foreach ($this->cardDefinitions->findActiveByRuleset($context['ruleset']) as $definition) {
            if ($this->matches($definition, $query, $context['section'], $present)) {
                $matched[] = $definition;
            }
        }

        $total = count($matched);
        $page = array_slice($matched, $query->offset, $query->limit);
        if ($page === []) {
            return ['items' => [], 'total' => $total];
        }

        $ids = array_map(static fn (CardDefinitionRecord $definition): int => $definition->getId(), $page);
        $views = $this->definitionViews->findViews($ids, true);
        $items = [];
        foreach ($ids as $definitionId) {
            $view = $views[$definitionId] ?? null;
            if (!is_array($view)) {
                throw new CardInvalidException('Card definition view is missing');
            }

            $items[] = $view;
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Проверяет кандидата по фильтру, требованиям и секции.
     *
     * @param CardDefinitionRecord $definition Определение.
     * @param CardDeckCandidateQuery $query Фильтр.
     * @param ManifestDeckSection|null $section Секция или null без секций.
     * @param array<int, true> $present Присутствующие в черновике id.
     *
     * @return bool Признак допуска.
     */
    private function matches(
        CardDefinitionRecord $definition,
        CardDeckCandidateQuery $query,
        ?ManifestDeckSection $section,
        array $present,
    ): bool {
        if ($query->setId !== null && $definition->getSetId() !== $query->setId) {
            return false;
        }

        if ($query->form !== null && $definition->getForm()->value !== $query->form) {
            return false;
        }

        if ($query->q !== null && $query->q !== '' && mb_stripos($definition->getName(), $query->q) === false) {
            return false;
        }

        if (!$definition->isDeckable()) {
            return false;
        }

        foreach ($definition->getRequiredCards() as $requiredId) {
            if (!isset($present[$requiredId])) {
                return false;
            }
        }

        return $section === null || $this->deckRules->matchesSection($definition, $section);
    }
}
