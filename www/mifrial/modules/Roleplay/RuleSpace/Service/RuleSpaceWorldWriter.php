<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Service;

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleRevisionRecord;
use Mifrial\Roleplay\Rule\Dto\RuleRevisionSlice;
use Mifrial\Roleplay\Rule\Exception\RuleConflictException;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceSpecRejectedException;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceRepository;

/**
 * Insert мира и публикация с указателем каталога.
 */
final class RuleSpaceWorldWriter
{
    /**
     * Создаёт писатель.
     *
     * @param IRules $rules Часы.
     * @param RuleSpaceRepository $ruleSpaceRepository Sidecar.
     * @param RuleSpaceCatalogBinder $catalogBinder Каталог.
     * @param RuleRevisionSpecGuard $specGuard Проверка spec состава.
     *
     * @return void
     */
    public function __construct(
        private readonly IRules $rules,
        private readonly RuleSpaceRepository $ruleSpaceRepository,
        private readonly RuleSpaceCatalogBinder $catalogBinder,
        private readonly RuleRevisionSpecGuard $specGuard,
    ) {
    }

    /**
     * Часы, sidecar и inherit состава.
     *
     * @param string $code Ключ.
     * @param string $name Подпись.
     * @param int $ownerUserId Владелец.
     * @param string $description Текст.
     * @param RuleRevisionSlice|null $sourceSlice Состав родителя.
     * @param int|null $inheritFromSpaceId Родитель.
     *
     * @return int Space id.
     */
    public function insertWorld(
        string $code,
        string $name,
        int $ownerUserId,
        string $description,
        ?RuleRevisionSlice $sourceSlice,
        ?int $inheritFromSpaceId,
    ): int {
        $spaceId = $this->rules->addSpace($name);
        $this->ruleSpaceRepository->add(
            $spaceId,
            $code,
            $name,
            $ownerUserId,
            $description,
            ...$this->provenance($sourceSlice, $inheritFromSpaceId),
        );
        if ($sourceSlice instanceof RuleRevisionSlice && $inheritFromSpaceId !== null) {
            $this->specGuard->assertRecords($sourceSlice->getItems());
            $revisionRecord = $this->rules->commit($spaceId, $this->keepEntries($sourceSlice));
            $this->catalogBinder->copyInherited(
                $inheritFromSpaceId,
                $sourceSlice->getRevision()->getRevision(),
                $spaceId,
                $revisionRecord->getRevision(),
            );
        }

        return $spaceId;
    }

    /**
     * Часы и указатель каталога.
     *
     * @param int $spaceId Мир.
     * @param array<int, RuleCommitEntry> $entries Keep/put.
     * @param RuleSpaceCatalog|null $catalog Снимок.
     * @param int|null $expectedRevision Голова, от которой собран состав.
     *
     * @return RuleRevisionRecord Ревизия.
     *
     * @throws RuleConflictException Если голова уже другая.
     * @throws RuleSpaceSpecRejectedException Если spec состава битая.
     */
    public function publishWithCatalog(
        int $spaceId,
        array $entries,
        ?RuleSpaceCatalog $catalog,
        ?int $expectedRevision = null,
    ): RuleRevisionRecord {
        $this->specGuard->assertEntries($spaceId, $entries, $expectedRevision);
        $revisionRecord = $this->rules->commit(
            $spaceId,
            $entries,
            $this->allowUnchangedComposition($spaceId, $entries, $catalog),
            $expectedRevision,
        );
        $this->catalogBinder->bindAfterCommit(
            $spaceId,
            $revisionRecord->getRevision(),
            $catalog,
            $this->compositionCodes($spaceId, $revisionRecord->getRevision()),
        );

        return $revisionRecord;
    }

    /**
     * Снимок каталога ревизии.
     *
     * @param int $spaceId Мир.
     * @param int $revision Номер.
     *
     * @return RuleSpaceCatalog Снимок.
     */
    public function getCatalog(int $spaceId, int $revision): RuleSpaceCatalog
    {
        return $this->catalogBinder->getCatalog($spaceId, $revision);
    }

    /**
     * Каталог-only: все keep и дерево не как latest.
     *
     * @param int $spaceId Мир.
     * @param array<int, RuleCommitEntry> $entries Пункты.
     * @param RuleSpaceCatalog|null $catalog Снимок.
     *
     * @return bool true, если часы принимают тот же состав.
     */
    private function allowUnchangedComposition(
        int $spaceId,
        array $entries,
        ?RuleSpaceCatalog $catalog,
    ): bool {
        if (!$catalog instanceof RuleSpaceCatalog || !$this->areAllKeep($entries)) {
            return false;
        }

        $latestCatalog = $this->catalogBinder->findLatestCatalog($spaceId);
        if ($latestCatalog === null) {
            return false;
        }

        return $latestCatalog->fingerprint() !== $catalog->fingerprint();
    }

    /**
     * Все пункты — keep.
     *
     * @param array<int, RuleCommitEntry> $entries Пункты.
     *
     * @return bool true, если нет put.
     */
    private function areAllKeep(array $entries): bool
    {
        foreach ($entries as $entry) {
            if ($entry->getVersionId() === null) {
                return false;
            }
        }

        return $entries !== [];
    }

    /**
     * Коды состава ревизии.
     *
     * @param int $spaceId Мир.
     * @param int $revision Номер.
     *
     * @return array<string, true> Коды.
     */
    private function compositionCodes(int $spaceId, int $revision): array
    {
        $ruleCodes = [];
        foreach ($this->rules->getRevision($spaceId, $revision)->getItems() as $versionRecord) {
            $ruleCodes[$versionRecord->getCode()] = true;
        }

        return $ruleCodes;
    }

    /**
     * Keep всех пунктов среза.
     *
     * @param RuleRevisionSlice $sourceSlice Родитель.
     *
     * @return array<int, RuleCommitEntry> Пункты.
     */
    private function keepEntries(RuleRevisionSlice $sourceSlice): array
    {
        $entries = [];
        foreach ($sourceSlice->getItems() as $versionRecord) {
            $entries[] = RuleCommitEntry::keep($versionRecord->getVersionId());
        }

        return $entries;
    }

    /**
     * Происхождение наследника: все поля или ни одного.
     *
     * @param RuleRevisionSlice|null $sourceSlice Состав родителя.
     * @param int|null $inheritFromSpaceId Родитель.
     *
     * @return array{0: int|null, 1: int|null, 2: int|null} Родитель и две ревизии.
     */
    private function provenance(?RuleRevisionSlice $sourceSlice, ?int $inheritFromSpaceId): array
    {
        if ($sourceSlice === null) {
            return [null, null, null];
        }

        $revision = $sourceSlice->getRevision()->getRevision();

        return [$inheritFromSpaceId, $revision, $revision];
    }
}
