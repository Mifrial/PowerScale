<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Map\Dto\MapRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * Проверка ссылок узлов на другие карты перед публикацией.
 *
 * Ссылки сознательно живут без внешнего ключа: цель может быть удалена.
 * Поэтому при сохранении проверяются существование и доступность цели, а
 * подвисшая ссылка в уже сохранённой карте просто не показывается гостю.
 */
final class MapLinkValidator
{
    /**
     * Создаёт валидатор.
     *
     * @param MapRepository $mapRepository Строки карт.
     * @param MapAccessService $accessService Доступ к картам.
     *
     * @return void
     */
    public function __construct(
        private readonly MapRepository $mapRepository,
        private readonly MapAccessService $accessService,
    ) {
    }

    /**
     * Проверяет ссылки всех узлов снимка.
     *
     * @param RequestActor $actor Автор публикации.
     * @param int|null $mapId Публикуемая карта или null для новой.
     * @param array<int, array<string, mixed>> $nodes Узлы снимка.
     *
     * @return void
     *
     * @throws MapInvalidException Если ссылка ведёт на себя, отсутствует или недоступна.
     */
    public function validate(RequestActor $actor, ?int $mapId, array $nodes): void
    {
        foreach ($nodes as $index => $node) {
            $linkedMapId = $node['linkedMapId'] ?? null;
            if (!is_int($linkedMapId)) {
                continue;
            }

            $path = 'nodes[' . $index . '].linkedMapId';
            if ($mapId !== null && $linkedMapId === $mapId) {
                throw new MapInvalidException($path . ' points to the map itself');
            }

            $target = $this->targetRecord($linkedMapId, $path);
            if (!$this->isVisible($actor, $target, $path)) {
                throw new MapInvalidException($path . ' target is not available');
            }
        }
    }

    /**
     * Читает цель ссылки.
     *
     * @param int $linkedMapId Id цели.
     * @param string $path Путь поля для сообщения.
     *
     * @return MapRecord Запись цели.
     *
     * @throws MapInvalidException Если цели нет.
     */
    private function targetRecord(int $linkedMapId, string $path): MapRecord
    {
        try {
            return $this->mapRepository->getById($linkedMapId);
        } catch (MapNotFoundException $exception) {
            throw new MapInvalidException($path . ' target was not found', $exception);
        }
    }

    /**
     * Видит ли автор цель ссылки.
     *
     * @param RequestActor $actor Автор.
     * @param MapRecord $target Цель.
     * @param string $path Путь поля.
     *
     * @return bool Флаг.
     *
     * @throws MapInvalidException Если цепочка папок цели битая.
     */
    private function isVisible(RequestActor $actor, MapRecord $target, string $path): bool
    {
        try {
            return $this->accessService->canView($actor, $target);
        } catch (MapInvalidException $exception) {
            throw new MapInvalidException($path . ' target is not available', $exception);
        }
    }
}
