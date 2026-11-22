<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryPackCreaturesInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryVariationCandidatesInput;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryListQuery;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;

/**
 * HTTP-сценарий пикера по вариациям подключённых паков.
 */
final class BestiaryPackPickerHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param IBestiaryPacks $packs Порт паков.
     * @param BestiaryCreatureRepository $creatures Существа.
     * @param BestiaryViewAssembler $viewAssembler Вид существа.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IBestiaryPacks $packs,
        private readonly BestiaryCreatureRepository $creatures,
        private readonly BestiaryViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Страница существ из объединения вариаций.
     *
     * @param FindBestiaryPackCreaturesInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если вход недопустим.
     */
    public function findForVariations(FindBestiaryPackCreaturesInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $scope = BestiaryScope::fromInput($input->scope);
        if ($scope === BestiaryScope::Game) {
            throw new BestiaryInvalidException('Game scope is not supported in pack picker');
        }

        $ids = [];
        if (!array_is_list($input->variationIds)) {
            throw new BestiaryInvalidException('Variation ids must be a list');
        }

        foreach ($input->variationIds as $variationId) {
            if (!is_int($variationId)) {
                throw new BestiaryInvalidException('Variation id is invalid');
            }

            $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
            if ($variation === null || !$variation->isActive() || !$variation->isPackActive()) {
                continue;
            }

            if ($variation->getPackScope() !== $scope->value) {
                throw new BestiaryInvalidException('Variation scope does not match the requested scope');
            }

            foreach ($this->packs->creatureIdsForVariation($variationId) as $creatureId) {
                if (!isset($ids[$creatureId])) {
                    $ids[$creatureId] = $variationId;
                }
            }
        }

        if ($ids === []) {
            return ['items' => [], 'total' => 0];
        }

        $limit = $input->limit->isPresent() ? (int) $input->limit->getValue() : 20;
        if ($limit < 1 || $limit > 100) {
            throw new BestiaryInvalidException('Pack creature page limit is out of range');
        }

        $tags = $input->tags->isPresent()
            ? array_column((new BestiaryCreatureTagNormalizer())->normalize($input->tags->getValue()), 'code')
            : [];
        $query = new BestiaryListQuery(
            $scope->value,
            $scope === BestiaryScope::Personal ? $actor->getUserId() : null,
            null,
            $input->query->isPresent() ? $input->query->getValue() : null,
            $input->cursor->isPresent() ? (int) $input->cursor->getValue() : 0,
            $limit,
            $tags,
        );

        $records = $this->creatures->findPageInIds(array_keys($ids), $query);
        $items = $this->viewAssembler->assembleMany($records);
        foreach ($items as &$item) {
            $item['variationId'] = $ids[$item['id']] ?? null;
        }

        unset($item);

        return [
            'items' => $items,
            'total' => $this->creatures->countInIds(array_keys($ids), $query),
        ];
    }

    /**
     * Кандидаты на вхождение: доступные актору существа пары мир/ревизия вариации.
     *
     * @param FindBestiaryVariationCandidatesInput $input JSON.
     *
     * @return array<string, mixed> `items` с полными видами существ.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function findCandidates(FindBestiaryVariationCandidatesInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $variation = $this->packs->getVariationForActor($input->variationId, $actor->getUserId());
        if ($variation === null) {
            throw new BestiaryNotFoundException('Variation was not found');
        }

        $scope = BestiaryScope::fromInput($variation->getPackScope());
        if ($scope === BestiaryScope::Game) {
            throw new BestiaryInvalidException('Game scope is not supported in pack candidates');
        }

        $limit = $input->limit->isPresent() ? (int) $input->limit->getValue() : 100;
        if ($limit < 1 || $limit > 100) {
            throw new BestiaryInvalidException('Pack candidate limit is out of range');
        }

        $ownerId = $scope === BestiaryScope::Personal ? $actor->getUserId() : null;
        $query = $input->query->isPresent() ? (string) $input->query->getValue() : null;
        $tags = $input->tags->isPresent()
            ? array_column((new BestiaryCreatureTagNormalizer())->normalize($input->tags->getValue()), 'code')
            : [];
        $attached = $this->packs->creatureIdsForVariation($variation->getId());

        $items = [];
        $cursor = 0;
        for ($page = 0; $page < 10 && count($items) < $limit; $page++) {
            $records = $this->creatures->findPage(new BestiaryListQuery(
                $scope->value,
                $ownerId,
                null,
                $query,
                $cursor,
                100,
                $tags,
            ));
            if ($records === []) {
                break;
            }

            foreach ($records as $record) {
                $version = $record->getVersion();
                if (
                    ($version['spaceId'] ?? null) !== $variation->getSpaceId()
                    || ($version['rulesRevision'] ?? null) !== $variation->getRevision()
                    || in_array($record->getId(), $attached, true)
                ) {
                    continue;
                }

                $items[] = $this->viewAssembler->assemble($record);
                if (count($items) >= $limit) {
                    break 2;
                }
            }

            $last = $records[array_key_last($records)];
            $cursor = $last->getId();
        }

        return ['items' => $items];
    }
}
