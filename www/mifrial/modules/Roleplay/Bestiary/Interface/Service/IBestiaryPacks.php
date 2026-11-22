<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Interface\Service;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;

/**
 * Публичная поверхность паков для Game (B7). Только чтение.
 */
interface IBestiaryPacks
{
    /**
     * Вариация, доступная актору на чтение, с контекстом пака.
     *
     * @param int $variationId Вариация.
     * @param int $userId Актор.
     *
     * @return BestiaryPackVariationRecord|null Запись или null.
     */
    public function getVariationForActor(int $variationId, int $userId): ?BestiaryPackVariationRecord;

    /**
     * Id существ вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, int> Id.
     */
    public function creatureIdsForVariation(int $variationId): array;

    /**
     * Входит ли существо в вариацию.
     *
     * @param int $creatureId Существо.
     * @param int $variationId Вариация.
     *
     * @return bool true, если входит.
     */
    public function isCreatureInVariation(int $creatureId, int $variationId): bool;
}
