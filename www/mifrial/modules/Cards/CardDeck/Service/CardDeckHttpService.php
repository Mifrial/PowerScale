<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardDeck\Dto\Action\CreateCardDeckInput;
use Mifrial\Cards\CardDeck\Dto\Action\DeactivateCardDeckInput;
use Mifrial\Cards\CardDeck\Dto\Action\FindCardDeckCandidatePageInput;
use Mifrial\Cards\CardDeck\Dto\Action\FindCardDeckPageInput;
use Mifrial\Cards\CardDeck\Dto\Action\GetCardDeckInput;
use Mifrial\Cards\CardDeck\Dto\Action\UpdateCardDeckEntriesInput;
use Mifrial\Cards\CardDeck\Dto\Action\UpdateCardDeckInput;
use Mifrial\Cards\CardDeck\Dto\CardDeckCandidateQuery;
use Mifrial\Cards\CardDeck\Dto\CardDeckNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckQuery;
use Mifrial\Cards\CardDeck\Exception\CardDeckDeniedException;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии колод карт.
 */
final class CardDeckHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardDecks $cardDecks Порт колод.
     * @param CardDeckViewAssembler $viewAssembler JSON.
     * @param CardDeckRules $deckRules Разбор состава.
     * @param CardDeckCandidates $candidates Подбор кандидатов секций.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardDecks $cardDecks,
        private readonly CardDeckViewAssembler $viewAssembler,
        private readonly CardDeckRules $deckRules,
        private readonly CardDeckCandidates $candidates,
    ) {
    }

    /**
     * Публичная страница активных колод.
     *
     * @param FindCardDeckPageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findPage(FindCardDeckPageInput $input): array
    {
        $query = new CardDeckQuery(
            $this->trimOrNull($input->q),
            $this->trimOrNull($input->ruleset),
            $this->trimOrNull($input->mode),
            $input->ownerId,
            $input->limit,
            $input->offset,
        );
        $items = [];
        foreach ($this->cardDecks->findDeckPage($query) as $record) {
            $items[] = $this->viewAssembler->assemble($record);
        }

        return ['items' => $items, 'total' => $this->cardDecks->countDeckPage($query)];
    }

    /**
     * Публичная страница кандидатов для секции колоды.
     *
     * @param FindCardDeckCandidatePageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findCandidates(FindCardDeckCandidatePageInput $input): array
    {
        $query = new CardDeckCandidateQuery(
            $input->ruleset,
            $input->mode,
            $this->trimOrNull($input->sectionCode),
            $this->trimOrNull($input->q),
            $this->trimOrNull($input->form),
            $input->setId,
            $this->deckRules->normalizePresentDefinitionIds($input->presentDefinitionIds),
            $input->limit,
            $input->offset,
        );

        return $this->candidates->findPage($query);
    }

    /**
     * Публичное чтение активной колоды с составом.
     *
     * @param GetCardDeckInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(GetCardDeckInput $input): array
    {
        return $this->assembleDetail($input->id);
    }

    /**
     * Создаёт колоду.
     *
     * @param CreateCardDeckInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(CreateCardDeckInput $input): array
    {
        $actor = $this->userAccess->requireKey(CardPermissionKeys::DECK_CREATE);
        $new = CardDeckNew::fromNormalized([
            'ruleset' => $input->ruleset,
            'mode' => $input->mode,
            'name' => $input->name,
        ]);

        return $this->viewAssembler->assemble($this->cardDecks->createDeck($actor, $new));
    }

    /**
     * Переименовывает колоду владельцем.
     *
     * @param UpdateCardDeckInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(UpdateCardDeckInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->viewAssembler->assemble($this->cardDecks->updateDeck($actor, $input->id, $input->name));
    }

    /**
     * Мягко выключает колоду владельцем.
     *
     * @param DeactivateCardDeckInput $input JSON.
     *
     * @return null Успех.
     */
    public function deactivate(DeactivateCardDeckInput $input): null
    {
        $actor = $this->userAccess->requireActor();
        $this->cardDecks->deactivateDeck($actor, $input->id);

        return null;
    }

    /**
     * Полностью заменяет состав колоды владельцем.
     *
     * @param UpdateCardDeckEntriesInput $input JSON.
     *
     * @return array<string, mixed> Обновлённый detail.
     */
    public function updateEntries(UpdateCardDeckEntriesInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $deck = $this->cardDecks->getDeck($input->id, true);
        if ($deck->getOwnerId() !== $actor->getUserId()) {
            throw new CardDeckDeniedException();
        }

        if (!$deck->isActive()) {
            throw new CardInvalidException('Card deck is inactive');
        }

        $entries = $this->deckRules->parseEntries($input->entries);
        $this->cardDecks->replaceDeckEntries($actor, $input->id, $entries);

        return $this->assembleDetail($input->id);
    }

    /**
     * Собирает detail колоды.
     *
     * @param int $deckId Колода.
     *
     * @return array<string, mixed> JSON.
     */
    private function assembleDetail(int $deckId): array
    {
        $deck = $this->cardDecks->getDeck($deckId);
        $entries = $this->cardDecks->findDeckEntries($deckId);

        return $this->viewAssembler->assembleDetail($deck, $entries);
    }

    /**
     * Trim строки или null для пустой.
     *
     * @param string|null $value Строка.
     *
     * @return string|null Строка или null.
     */
    private function trimOrNull(?string $value): ?string
    {
        $trimmed = trim($value ?? '');

        return $trimmed === '' ? null : $trimmed;
    }
}
