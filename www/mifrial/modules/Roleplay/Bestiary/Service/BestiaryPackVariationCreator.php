<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\PackVariationCreationResult;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackCreatureRepository;
use RuntimeException;
use Throwable;

/**
 * Создание вариации пака: пустой или переносом существ через B4.
 */
final class BestiaryPackVariationCreator
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryPacks $packs Паки.
     * @param BestiaryPackVariations $variations Вариации.
     * @param BestiaryPackCreatureRepository $members Вхождения.
     * @param BestiaryCopier $copier Перенос существ.
     * @param BestiaryVariationRules $rules Проверка мир/ревизия.
     * @param ISmartTableGateway $gateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPacks $packs,
        private readonly BestiaryPackVariations $variations,
        private readonly BestiaryPackCreatureRepository $members,
        private readonly BestiaryCopier $copier,
        private readonly BestiaryVariationRules $rules,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Создаёт вариацию под пару мир/ревизия.
     *
     * @param int $packId Пак.
     * @param int|null $sourceVariationId Вариация-источник или null.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     * @param RequestActor $actor Актор.
     *
     * @return PackVariationCreationResult Итог.
     *
     * @throws BestiaryConflictException Если пара уже занята.
     * @throws BestiaryInvalidException Если вход или правила недопустимы.
     */
    public function create(
        int $packId,
        ?int $sourceVariationId,
        int $spaceId,
        int $revision,
        RequestActor $actor,
    ): PackVariationCreationResult {
        $pack = $this->packs->getWritable($packId, $actor);
        if (!$pack->isActive()) {
            throw new BestiaryInvalidException('Inactive pack cannot get a new variation');
        }

        $spaceCode = $this->rules->resolve($spaceId, $revision);
        if ($this->variations->findForPair($packId, $spaceId, $revision) !== null) {
            throw new BestiaryConflictException('Variation for this revision already exists');
        }

        $source = $sourceVariationId === null
            ? null
            : $this->variations->getForActor($sourceVariationId, $actor);
        if ($source !== null && $source->getPackId() !== $packId) {
            throw new BestiaryInvalidException('Source variation belongs to another pack');
        }

        $created = null;
        $failure = null;
        try {
            $this->gateway->transaction(function () use (
                &$created,
                &$failure,
                $pack,
                $source,
                $sourceVariationId,
                $spaceId,
                $spaceCode,
                $revision,
                $actor,
            ): void {
                $created = $this->variations->addRaw(
                    $pack->getId(),
                    $spaceId,
                    $spaceCode,
                    $revision,
                    $sourceVariationId,
                );

                if ($source === null) {
                    return;
                }

                foreach ($this->members->getListByVariation($source->getId()) as $entry) {
                    $result = $this->copier->copyTo(
                        $entry->getCreatureId(),
                        $pack->getScope(),
                        $actor,
                        null,
                        $spaceId,
                        $revision,
                    );
                    if ($result->creature === null) {
                        $failure = PackVariationCreationResult::conflicted($result->conflicts, $result->choices);

                        throw new RuntimeException('Variation copy conflict');
                    }

                    $this->members->add(
                        $created->getId(),
                        $result->creature->getId(),
                        $entry->getSectionCode(),
                        $entry->getSortOrder(),
                    );
                }
            });
        } catch (Throwable $exception) {
            if ($failure !== null) {
                return $failure;
            }

            throw $exception;
        }

        if ($created === null) {
            throw new BestiaryInvalidException('Variation creation returned no row');
        }

        return PackVariationCreationResult::done(
            $this->variations->withSpaceName($created->withPackContext($pack, true)),
        );
    }
}
