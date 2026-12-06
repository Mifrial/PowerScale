<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Снимок карты собирается из разделов: каждый писатель — своя сущность,
// объединять их значило бы смешать области, ленты, узлы и связки.

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * Запись снимка карты: строка карты, затем сущности и связки.
 */
final class MapSaveWriter
{
    /**
     * Создаёт писатель.
     *
     * @param MapRepository $mapRepository Строки карт.
     * @param MapVariantWriter $variantWriter Варианты.
     * @param MapNodeWriter $nodeWriter Узлы.
     * @param MapGroupSaveWriter $groupWriter Группы областей.
     * @param MapGraphSaveWriter $graphWriter Области.
     * @param MapLineSaveWriter $lineWriter Ленты.
     * @param MapLinkSaveWriter $linkWriter Размещения и формы.
     * @param MapSymbolSaveWriter $symbolWriter Штампы карты.
     *
     * @return void
     */
    public function __construct(
        private readonly MapRepository $mapRepository,
        private readonly MapVariantWriter $variantWriter,
        private readonly MapNodeWriter $nodeWriter,
        private readonly MapGroupSaveWriter $groupWriter,
        private readonly MapGraphSaveWriter $graphWriter,
        private readonly MapLineSaveWriter $lineWriter,
        private readonly MapLinkSaveWriter $linkWriter,
        private readonly MapSymbolSaveWriter $symbolWriter,
    ) {
    }

    /**
     * Пишет снимок карты.
     *
     * @param RequestActor $actor Актор.
     * @param int|null $mapId Карта или null для новой.
     * @param array<string, mixed> $data Нормализованные данные.
     * @param string $folderCode Папка новой карты или ''.
     *
     * @return int Id карты.
     */
    public function write(RequestActor $actor, ?int $mapId, array $data, string $folderCode = ''): int
    {
        $isNew = $mapId === null;
        $mapId = $this->writeMap($actor, $mapId, $data, $folderCode);
        $variantMap = $this->variantWriter->write($mapId, $data['variants'], $isNew);
        $nodeMap = $this->nodeWriter->write($mapId, $data['nodes']);
        $groupMap = $this->groupWriter->write($mapId, $data['groups']);
        $areaMap = $this->graphWriter->areas($mapId, $data['areas'], $nodeMap, $groupMap);
        $this->lineWriter->write($variantMap, $data['lines']);
        $this->linkWriter->placements($variantMap, $data['nodes'], $nodeMap);
        $this->linkWriter->shapes($variantMap, $data['areas'], $areaMap);
        if (isset($data['symbols'])) {
            $this->symbolWriter->write($mapId, $data['symbols'], $nodeMap);
        }

        $this->touchMap($mapId, $actor, $isNew);

        return $mapId;
    }

    /**
     * Создаёт или правит строку карты.
     *
     * @param RequestActor $actor Актор.
     * @param int|null $mapId Карта.
     * @param array<string, mixed> $data Данные.
     * @param string $folderCode Папка новой карты или ''.
     *
     * @return int Id карты.
     */
    private function writeMap(RequestActor $actor, ?int $mapId, array $data, string $folderCode): int
    {
        if ($mapId !== null) {
            $this->mapRepository->update($mapId, $this->mapFields($data));

            return $mapId;
        }

        return $this->mapRepository->add(
            $actor->getUserId(),
            $data['name'],
            $data['description'],
            $data['visibility'],
            $data['fillOpacity'],
            $folderCode,
            $data['kind'] ?? 'art',
        );
    }

    /**
     * Поля строки карты.
     *
     * @param array<string, mixed> $data Данные.
     *
     * @return array<string, mixed> Поля.
     */
    private function mapFields(array $data): array
    {
        $fields = [
            'name' => $data['name'],
            'description' => $data['description'],
            'visibility' => $data['visibility'],
            'fill_opacity' => $data['fillOpacity'],
        ];
        // Поле не пришло — не трогаем: старый клиент не должен сбрасывать вид.
        if (array_key_exists('kind', $data)) {
            $fields['kind'] = $data['kind'];
        }

        return $fields;
    }

    /**
     * Версия, время и автор публикации.
     *
     * @param int $mapId Карта.
     * @param RequestActor $actor Актор.
     * @param bool $isNew Новая карта.
     *
     * @return void
     */
    private function touchMap(int $mapId, RequestActor $actor, bool $isNew): void
    {
        $mapRecord = $this->mapRepository->getById($mapId);
        $this->mapRepository->update($mapId, [
            'version' => $isNew ? 1 : $mapRecord->getVersion() + 1,
            'updated_at' => DateTime::now(),
            'updated_by' => $actor->getUserId(),
        ]);
    }
}
