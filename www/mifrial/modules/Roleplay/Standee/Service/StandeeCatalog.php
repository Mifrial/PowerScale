<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Repository\StandeeFrameRepository;
use Mifrial\Roleplay\Standee\Repository\StandeePackRepository;

/**
 * Чтение каталога наборов моделек.
 */
final class StandeeCatalog
{
    /**
     * Создаёт каталог.
     *
     * @param StandeePackRepository $packs Наборы.
     * @param StandeeFrameRepository $frames Кадры.
     * @param StandeeFrameAssets $assets Ассеты кадров.
     * @param StandeeViewAssembler $assembler JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly StandeePackRepository $packs,
        private readonly StandeeFrameRepository $frames,
        private readonly StandeeFrameAssets $assets,
        private readonly StandeeViewAssembler $assembler,
    ) {
    }

    /**
     * Активные и целые наборы.
     *
     * @return array<int, array<string, mixed>> Наборы.
     */
    public function list(): array
    {
        $packs = $this->packs->findActive();
        $frames = $this->groupFrames($this->frames->findMany($this->ids($packs)));
        $views = [];
        foreach ($packs as $pack) {
            $packFrames = $frames[$pack->getId()] ?? [];
            $packAssets = $this->assets->usable($packFrames, $pack);
            $view = $this->assembler->pack($pack, $packFrames, $packAssets);
            if ($view['isBroken'] === true) {
                continue;
            }

            $views[] = $view;
        }

        return $views;
    }

    /**
     * Набор для админки.
     *
     * @param int $packId Набор.
     *
     * @return array<string, mixed> Набор.
     */
    public function get(int $packId): array
    {
        $pack = $this->packs->getById($packId);
        $frames = $this->frames->findByPack($packId);

        return $this->assembler->pack($pack, $frames, $this->assets->usable($frames, $pack));
    }

    /**
     * Страница наборов.
     *
     * @param string|null $search Подстрока.
     * @param bool|null $isActive Фильтр.
     * @param bool|null $isListed Фильтр.
     * @param int $limit Размер.
     * @param int $offset Сдвиг.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findPage(
        ?string $search,
        ?bool $isActive,
        ?bool $isListed,
        int $limit,
        int $offset,
    ): array {
        $page = $this->packs->findPage($search, $isActive, $isListed, $limit, $offset);
        $packs = $page->getItems();
        $frames = $this->groupFrames($this->frames->findMany($this->ids($packs)));
        $items = [];
        foreach ($packs as $pack) {
            $packFrames = $frames[$pack->getId()] ?? [];
            $items[] = $this->assembler->pack(
                $pack,
                $packFrames,
                $this->assets->usable($packFrames, $pack),
            );
        }

        return ['items' => $items, 'total' => $page->getTotal()];
    }

    /**
     * Id наборов.
     *
     * @param array<int, StandeePackRecord> $packs Наборы.
     *
     * @return array<int, int> Id.
     */
    private function ids(array $packs): array
    {
        $ids = [];
        foreach ($packs as $pack) {
            $ids[] = $pack->getId();
        }

        return $ids;
    }

    /**
     * Кадры по наборам.
     *
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     *
     * @return array<int, array<int, StandeeFrameRecord>> Набор → кадры.
     */
    private function groupFrames(array $frames): array
    {
        $grouped = [];
        foreach ($frames as $frame) {
            $grouped[$frame->getPackId()][] = $frame;
        }

        return $grouped;
    }
}
