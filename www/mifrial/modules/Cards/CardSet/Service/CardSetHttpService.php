<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardSet\Dto\Action\CreateCardSetInput;
use Mifrial\Cards\CardSet\Dto\Action\DeactivateCardSetInput;
use Mifrial\Cards\CardSet\Dto\Action\FindCardSetPageInput;
use Mifrial\Cards\CardSet\Dto\Action\GetCardSetInput;
use Mifrial\Cards\CardSet\Dto\Action\UpdateCardSetInput;
use Mifrial\Cards\CardSet\Dto\CardSetNew;
use Mifrial\Cards\CardSet\Dto\CardSetQuery;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии наборов карт.
 */
final class CardSetHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardSets $cardSets Порт наборов.
     * @param CardSetViewAssembler $viewAssembler JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardSets $cardSets,
        private readonly CardSetViewAssembler $viewAssembler = new CardSetViewAssembler(),
    ) {
    }

    /**
     * Публичная страница активных наборов.
     *
     * @param FindCardSetPageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findPage(FindCardSetPageInput $input): array
    {
        $query = new CardSetQuery(
            $this->trimOrNull($input->q),
            $this->trimOrNull($input->ruleset),
            $input->ownerId,
            $input->limit,
            $input->offset,
        );
        $items = [];
        foreach ($this->cardSets->findSetPage($query) as $record) {
            $items[] = $this->viewAssembler->assemble($record);
        }

        return ['items' => $items, 'total' => $this->cardSets->countSetPage($query)];
    }

    /**
     * Публичное чтение активного набора.
     *
     * @param GetCardSetInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(GetCardSetInput $input): array
    {
        return $this->viewAssembler->assemble($this->cardSets->getSet($input->setId));
    }

    /**
     * Создаёт набор.
     *
     * @param CreateCardSetInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(CreateCardSetInput $input): array
    {
        $actor = $this->userAccess->requireKey(CardPermissionKeys::SET_CREATE);
        $new = CardSetNew::fromNormalized(['ruleset' => $input->ruleset, 'name' => $input->name]);

        return $this->viewAssembler->assemble($this->cardSets->createSet($actor, $new));
    }

    /**
     * Переименовывает набор владельцем.
     *
     * @param UpdateCardSetInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(UpdateCardSetInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->viewAssembler->assemble($this->cardSets->updateSet($actor, $input->setId, $input->name));
    }

    /**
     * Мягко выключает набор владельцем.
     *
     * @param DeactivateCardSetInput $input JSON.
     *
     * @return null Успех.
     */
    public function deactivate(DeactivateCardSetInput $input): null
    {
        $actor = $this->userAccess->requireActor();
        $this->cardSets->deactivateSet($actor, $input->setId);

        return null;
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
