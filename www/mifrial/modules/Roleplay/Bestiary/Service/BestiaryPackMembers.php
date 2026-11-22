<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryRevisionMismatchException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackSectionRepository;

/**
 * Вхождения существ в вариации паков с проверкой ревизии.
 */
final class BestiaryPackMembers
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryPackVariations $variations Вариации.
     * @param BestiaryPackCreatureRepository $members Вхождения.
     * @param BestiaryPackSectionRepository $sections Разделы.
     * @param IBestiaryCreatures $creatures Существа.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackVariations $variations,
        private readonly BestiaryPackCreatureRepository $members,
        private readonly BestiaryPackSectionRepository $sections,
        private readonly IBestiaryCreatures $creatures,
    ) {
    }

    /**
     * Добавляет существо в вариацию.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param string|null $sectionCode Раздел.
     * @param int $sortOrder Порядок.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackCreatureRecord Вхождение.
     *
     * @throws BestiaryDeniedException Если нет права записи в пак.
     * @throws BestiaryInvalidException Если пак/вариация деактивированы или раздел чужой.
     * @throws BestiaryRevisionMismatchException Если ревизия существа другая.
     */
    public function add(
        int $variationId,
        int $creatureId,
        ?string $sectionCode,
        int $sortOrder,
        RequestActor $actor,
    ): BestiaryPackCreatureRecord {
        $variation = $this->variations->getForActor($variationId, $actor);
        if (!$variation->canWrite()) {
            throw new BestiaryDeniedException('Only the pack owner or a bypass actor can fill a pack');
        }

        if (!$variation->isActive() || !$variation->isPackActive()) {
            throw new BestiaryInvalidException('Inactive pack or variation cannot accept creatures');
        }

        $creature = $this->creatures->getForActor($creatureId, $actor->getUserId());
        $version = $creature->getVersion();
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if ($spaceId !== $variation->getSpaceId() || $revision !== $variation->getRevision()) {
            throw new BestiaryRevisionMismatchException(
                $variation->getSpaceId(),
                $variation->getRevision(),
                is_int($spaceId) ? $spaceId : 0,
                is_int($revision) ? $revision : 0,
            );
        }

        $this->members->assertSectionCode(
            $variation->getPackId(),
            $sectionCode,
            $this->sections->codesForPack($variation->getPackId()),
        );

        return $this->members->add($variationId, $creatureId, $sectionCode, $sortOrder);
    }

    /**
     * Переносит вхождение в другой раздел той же вариации.
     *
     * Существо и его лист не меняются — двигается только принадлежность к разделу.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param string|null $sectionCode Новый раздел (null — корень).
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackCreatureRecord Вхождение после переноса.
     *
     * @throws BestiaryDeniedException Если нет права записи в пак.
     * @throws BestiaryInvalidException Если пак/вариация деактивированы или раздел чужой.
     * @throws BestiaryNotFoundException Если вхождения нет.
     */
    public function move(
        int $variationId,
        int $creatureId,
        ?string $sectionCode,
        RequestActor $actor,
    ): BestiaryPackCreatureRecord {
        $variation = $this->variations->getForActor($variationId, $actor);
        if (!$variation->canWrite()) {
            throw new BestiaryDeniedException('Only the pack owner or a bypass actor can change a pack');
        }

        if (!$variation->isActive() || !$variation->isPackActive()) {
            throw new BestiaryInvalidException('Inactive pack or variation cannot change creatures');
        }

        $entry = $this->members->find($variationId, $creatureId);
        if ($entry === null) {
            throw new BestiaryNotFoundException('Pack creature was not found');
        }

        $this->members->assertSectionCode(
            $variation->getPackId(),
            $sectionCode,
            $this->sections->codesForPack($variation->getPackId()),
        );

        if ($entry->getSectionCode() === $sectionCode) {
            return $entry;
        }

        return $this->members->setSection(
            $variationId,
            $creatureId,
            $sectionCode,
            $this->members->nextSortOrder($variationId, $sectionCode),
        );
    }

    /**
     * Убирает существо из вариации.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если нет права записи.
     */
    public function remove(int $variationId, int $creatureId, RequestActor $actor): void
    {
        $variation = $this->variations->getForActor($variationId, $actor);
        if (!$variation->canWrite()) {
            throw new BestiaryDeniedException('Only the pack owner or a bypass actor can change a pack');
        }

        $this->members->remove($variationId, $creatureId);
    }

    /**
     * Id существ вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, int> Id.
     */
    public function creatureIdsForVariation(int $variationId): array
    {
        return $this->members->creatureIdsForVariation($variationId);
    }

    /**
     * Вхождения вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, BestiaryPackCreatureRecord> Вхождения.
     */
    public function entriesForVariation(int $variationId): array
    {
        return $this->members->getListByVariation($variationId);
    }

    /**
     * Входит ли существо в вариацию.
     *
     * @param int $creatureId Существо.
     * @param int $variationId Вариация.
     *
     * @return bool true, если входит.
     */
    public function isCreatureInVariation(int $creatureId, int $variationId): bool
    {
        return $this->members->isCreatureInVariation($creatureId, $variationId);
    }
}
