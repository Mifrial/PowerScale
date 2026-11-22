<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackView;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Throwable;

/**
 * Сборка полного вида пака для `bestiary.getPack`.
 */
final class BestiaryPackViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param BestiaryPacks $packs Паки.
     * @param BestiaryPackSections $sections Разделы.
     * @param BestiaryPackVariations $variations Вариации.
     * @param BestiaryPackMembers $members Вхождения.
     * @param BestiaryPackAccess $access Права на пак.
     * @param IBestiaryCreatures $creatures Существа библиотеки.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPacks $packs,
        private readonly BestiaryPackSections $sections,
        private readonly BestiaryPackVariations $variations,
        private readonly BestiaryPackMembers $members,
        private readonly BestiaryPackAccess $access,
        private readonly IBestiaryCreatures $creatures,
    ) {
    }

    /**
     * Собирает вид пака.
     *
     * @param int $packId Пак.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackView Вид.
     */
    public function assemble(int $packId, RequestActor $actor): BestiaryPackView
    {
        $pack = $this->packs->getForActor($packId, $actor);
        $sections = $this->sections->getListForPack($packId, $actor);
        $variations = $this->variations->getListForPack($packId, $actor);
        $creatures = [];
        foreach ($variations as $variation) {
            foreach ($this->members->entriesForVariation($variation->getId()) as $entry) {
                $creatures[] = $entry->withCreatureName($this->creatureName($entry->getCreatureId()));
            }
        }

        return new BestiaryPackView(
            $pack,
            $sections,
            $variations,
            $creatures,
            $this->access->canWrite($pack, $actor),
        );
    }

    /**
     * Имя существа из библиотеки; недоступная строка остаётся без имени.
     *
     * @param int $creatureId Id существа.
     *
     * @return string Имя.
     */
    private function creatureName(int $creatureId): string
    {
        try {
            return $this->creatures->get($creatureId)->getName();
        } catch (Throwable) {
            return '';
        }
    }
}
