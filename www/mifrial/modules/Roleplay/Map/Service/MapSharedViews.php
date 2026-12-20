<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * Снимки карт для игрового модуля.
 *
 * Карта отдаётся только на чтение: `canEdit = false`, `publicInfo` есть,
 * `gmInfo` нет. Секреты ведущего остаются в редакторе карты.
 */
final class MapSharedViews implements IMapSharedViews
{
    /**
     * Создаёт чтение.
     *
     * @param MapRepository $mapRepository Строки карт.
     * @param MapAccessService $accessService Доступ к картам.
     * @param MapDetailService $detailService Снимок.
     * @param MapViewAssembler $viewAssembler JSON.
     * @param MapLinkResolver $linkResolver Связанные карты.
     *
     * @return void
     */
    public function __construct(
        private readonly MapRepository $mapRepository,
        private readonly MapAccessService $accessService,
        private readonly MapDetailService $detailService,
        private readonly MapViewAssembler $viewAssembler,
        private readonly MapLinkResolver $linkResolver,
    ) {
    }

    /**
     * Краткие карты по id.
     *
     * @param array<int, int> $mapIds Id карт.
     *
     * @return array<int, array<string, mixed>> id карты → JSON.
     */
    public function summaries(array $mapIds): array
    {
        $summaries = [];
        foreach ($mapIds as $mapId) {
            try {
                $mapRecord = $this->mapRepository->getById($mapId);
            } catch (MapNotFoundException | MapInvalidException) {
                continue;
            }

            $summaries[$mapId] = $this->viewAssembler->assembleSummary($mapRecord);
        }

        return $summaries;
    }

    /**
     * Полный снимок карты без проверки обычной видимости.
     *
     * @param int $mapId Карта.
     * @param array<int, int> $allowedMapIds Id карт, доступных актору для ссылок.
     *
     * @return array<string, mixed> JSON снимка.
     */
    public function load(int $mapId, array $allowedMapIds): array
    {
        $detail = $this->detailService->loadUnrestricted($mapId);

        return $this->viewAssembler->assembleDetail(
            $detail,
            $this->linkResolver->resolveAllowed($detail->getNodes(), $allowedMapIds),
            true,
            true,
        );
    }

    /**
     * Может ли актор видеть карту по обычным правилам.
     *
     * @param RequestActor $actor Актор.
     * @param int $mapId Карта.
     *
     * @return bool Флаг.
     */
    public function canView(RequestActor $actor, int $mapId): bool
    {
        try {
            return $this->accessService->canView($actor, $this->mapRepository->getById($mapId));
        } catch (MapNotFoundException | MapInvalidException) {
            return false;
        }
    }
}
