<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardSet\Dto\Action\CreateCardDefinitionInput;
use Mifrial\Cards\CardSet\Dto\Action\DeactivateCardDefinitionInput;
use Mifrial\Cards\CardSet\Dto\Action\FindCardDefinitionPageInput;
use Mifrial\Cards\CardSet\Dto\Action\GetCardDefinitionInput;
use Mifrial\Cards\CardSet\Dto\Action\UpdateCardDefinitionInput;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionQuery;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии определений карт.
 */
final class CardDefinitionHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardDefinitions $cardDefinitions Порт определений.
     * @param CardDefinitionViewAssembler $viewAssembler JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardDefinitions $cardDefinitions,
        private readonly CardDefinitionViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Публичная страница активных определений.
     *
     * @param FindCardDefinitionPageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findPage(FindCardDefinitionPageInput $input): array
    {
        $query = new CardDefinitionQuery(
            $this->trimOrNull($input->q),
            $this->trimOrNull($input->form),
            $input->setId,
            $this->trimOrNull($input->ruleset),
            $input->limit,
            $input->offset,
        );
        $items = [];
        foreach ($this->cardDefinitions->findDefinitionPage($query) as $record) {
            $items[] = $this->viewAssembler->assemble($record);
        }

        return ['items' => $items, 'total' => $this->cardDefinitions->countDefinitionPage($query)];
    }

    /**
     * Публичное чтение активного определения.
     *
     * @param GetCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(GetCardDefinitionInput $input): array
    {
        return $this->viewAssembler->assemble($this->cardDefinitions->getDefinition($input->id));
    }

    /**
     * Создаёт определение карты.
     *
     * @param CreateCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(CreateCardDefinitionInput $input): array
    {
        $actor = $this->userAccess->requireKey(CardPermissionKeys::SET_CREATE);
        $new = CardDefinitionNew::fromNormalized([
            'setId' => $input->setId,
            'form' => $input->form,
            'types' => $input->types,
            'name' => $input->name,
            'fields' => $input->fields,
            'imageId' => $input->imageId,
            'imageDisplay' => $input->imageDisplay,
            'startingCards' => $input->startingCards,
            'startingCounters' => $input->startingCounters,
            'requiredCards' => $input->requiredCards,
            'deckable' => $input->deckable,
        ]);

        return $this->viewAssembler->assemble($this->cardDefinitions->createDefinition($actor, $new));
    }

    /**
     * Обновляет определение карты.
     *
     * @param UpdateCardDefinitionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(UpdateCardDefinitionInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $patch = CardDefinitionPatch::fromNormalized([
            'form' => $input->form,
            'types' => $input->types,
            'name' => $input->name,
            'fields' => $input->fields,
            'imageId' => $input->imageId,
            'imageDisplay' => $input->imageDisplay,
            'startingCards' => $input->startingCards,
            'startingCounters' => $input->startingCounters,
            'requiredCards' => $input->requiredCards,
            'deckable' => $input->deckable,
        ]);

        return $this->viewAssembler->assemble(
            $this->cardDefinitions->updateDefinition($actor, $input->id, $patch),
        );
    }

    /**
     * Мягко выключает определение карты.
     *
     * @param DeactivateCardDefinitionInput $input JSON.
     *
     * @return null Успех.
     */
    public function deactivate(DeactivateCardDefinitionInput $input): null
    {
        $actor = $this->userAccess->requireActor();
        $this->cardDefinitions->deactivateDefinition($actor, $input->id);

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
