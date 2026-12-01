<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Roleplay\Map\Dto\MapFolderValues;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Валидация дерева папок библиотеки: предел, глубина, дубли, родители, циклы.
 */
final class MapFolderTreeValidator
{
    private const MAX_FOLDERS = 500;

    private const MAX_DEPTH = 5;

    /**
     * Создаёт валидатор.
     *
     * @param MapFolderNormalizer $normalizer Нормализация кодов.
     *
     * @return void
     */
    public function __construct(
        private readonly MapFolderNormalizer $normalizer,
    ) {
    }

    /**
     * Проверяет дерево и возвращает нормализованные узлы.
     *
     * @param array<mixed> $folders Узлы входа.
     *
     * @return array<int, MapFolderValues> Узлы.
     *
     * @throws MapInvalidException Если дерево некорректно.
     */
    public function validate(array $folders): array
    {
        if (!array_is_list($folders) || count($folders) > self::MAX_FOLDERS) {
            throw new MapInvalidException('Map folder limit is exceeded');
        }

        $values = [];
        $codes = [];
        foreach ($folders as $row) {
            $folder = $this->normalize(MapFolderValues::fromInput($row));
            if (isset($codes[$folder->code])) {
                throw new MapInvalidException('Map folder code is duplicated');
            }

            $codes[$folder->code] = true;
            $values[] = $folder;
        }

        $this->assertParents($values, $codes);
        $this->assertDepth($values);

        return $values;
    }

    /**
     * Нормализует код и код родителя узла.
     *
     * @param MapFolderValues $folder Узел.
     *
     * @return MapFolderValues Узел с нормализованными кодами.
     *
     * @throws MapInvalidException Если код некорректен.
     */
    private function normalize(MapFolderValues $folder): MapFolderValues
    {
        return new MapFolderValues(
            $this->normalizer->normalizeCode($folder->code),
            $folder->name,
            $folder->description,
            $folder->parentCode === '' ? '' : $this->normalizer->normalizeCode($folder->parentCode),
            $folder->sortOrder,
            $folder->icon,
            $folder->visibility,
        );
    }

    /**
     * Проверяет, что все родители известны или являются корнем.
     *
     * @param array<int, MapFolderValues> $folders Узлы.
     * @param array<string, bool> $codes Коды узлов.
     *
     * @return void
     *
     * @throws MapInvalidException Если родитель неизвестен.
     */
    private function assertParents(array $folders, array $codes): void
    {
        foreach ($folders as $folder) {
            if ($folder->parentCode !== '' && !isset($codes[$folder->parentCode])) {
                throw new MapInvalidException('Map folder parent is unknown');
            }
        }
    }

    /**
     * Проверяет глубину и отсутствие циклов.
     *
     * @param array<int, MapFolderValues> $folders Узлы.
     *
     * @return void
     *
     * @throws MapInvalidException Если дерево глубже предела или циклично.
     */
    private function assertDepth(array $folders): void
    {
        foreach ($folders as $folder) {
            if ($this->depthOf($folders, $folder) > self::MAX_DEPTH) {
                throw new MapInvalidException('Map folder tree is too deep');
            }
        }
    }

    /**
     * Глубина узла от корня с проверкой циклов.
     *
     * @param array<int, MapFolderValues> $folders Узлы.
     * @param MapFolderValues $folder Узел.
     *
     * @return int Глубина.
     *
     * @throws MapInvalidException Если дерево циклично.
     */
    private function depthOf(array $folders, MapFolderValues $folder): int
    {
        $seen = [$folder->code => true];
        $parent = $folder->parentCode;
        $depth = 1;
        while ($parent !== '') {
            if (isset($seen[$parent])) {
                throw new MapInvalidException('Map folder tree has a cycle');
            }

            $seen[$parent] = true;
            $depth++;
            $parent = $this->parentOf($folders, $parent);
        }

        return $depth;
    }

    /**
     * Родитель узла по коду.
     *
     * @param array<int, MapFolderValues> $folders Узлы.
     * @param string $code Код узла.
     *
     * @return string Код родителя или '' для корня.
     */
    private function parentOf(array $folders, string $code): string
    {
        foreach ($folders as $folder) {
            if ($folder->code === $code) {
                return $folder->parentCode;
            }
        }

        return '';
    }
}
