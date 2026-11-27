<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderValues;

/**
 * Валидация дерева папок NPC: предел, глубина, дубли, родители, циклы.
 */
final class GameNpcFolderTreeValidator
{
    private const MAX_FOLDERS = 500;

    private const MAX_DEPTH = 5;

    /**
     * Создаёт валидатор.
     *
     * @param GameNpcFolderNormalizer $normalizer Нормализация кодов.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcFolderNormalizer $normalizer,
    ) {
    }

    /**
     * Проверяет дерево и возвращает нормализованные узлы.
     *
     * @param array<mixed> $folders Узлы входа.
     *
     * @return array<int, GameNpcFolderValues> Узлы.
     *
     * @throws ActionException INVALID_PARAMS, если дерево некорректно.
     */
    public function validate(array $folders): array
    {
        if (!array_is_list($folders) || count($folders) > self::MAX_FOLDERS) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folders limit');
        }

        $values = [];
        $codes = [];
        foreach ($folders as $row) {
            $folder = $this->normalize(GameNpcFolderValues::fromInput($row));
            if (isset($codes[$folder->code])) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folder code is duplicated');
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
     * @param GameNpcFolderValues $folder Узел.
     *
     * @return GameNpcFolderValues Узел с нормализованными кодами.
     *
     * @throws ActionException INVALID_PARAMS, если код некорректен.
     */
    private function normalize(GameNpcFolderValues $folder): GameNpcFolderValues
    {
        return new GameNpcFolderValues(
            $this->normalizer->normalizeCode($folder->code),
            $folder->name,
            $folder->description,
            $folder->parentCode === '' ? '' : $this->normalizer->normalizeCode($folder->parentCode),
            $folder->sortOrder,
            $folder->icon,
        );
    }

    /**
     * Проверяет, что все родители известны или являются корнем.
     *
     * @param array<int, GameNpcFolderValues> $folders Узлы.
     * @param array<string, bool> $codes Коды узлов.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS, если родитель неизвестен.
     */
    private function assertParents(array $folders, array $codes): void
    {
        foreach ($folders as $folder) {
            if ($folder->parentCode !== '' && !isset($codes[$folder->parentCode])) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folder parent is unknown');
            }
        }
    }

    /**
     * Проверяет глубину и отсутствие циклов.
     *
     * @param array<int, GameNpcFolderValues> $folders Узлы.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS, если дерево глубже предела или циклично.
     */
    private function assertDepth(array $folders): void
    {
        foreach ($folders as $folder) {
            if ($this->depthOf($folders, $folder) > self::MAX_DEPTH) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folder tree is too deep');
            }
        }
    }

    /**
     * Глубина узла от корня с проверкой циклов.
     *
     * @param array<int, GameNpcFolderValues> $folders Узлы.
     * @param GameNpcFolderValues $folder Узел.
     *
     * @return int Глубина.
     *
     * @throws ActionException INVALID_PARAMS, если дерево циклично.
     */
    private function depthOf(array $folders, GameNpcFolderValues $folder): int
    {
        $seen = [$folder->code => true];
        $parent = $folder->parentCode;
        $depth = 1;
        while ($parent !== '') {
            if (isset($seen[$parent])) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folder tree has a cycle');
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
     * @param array<int, GameNpcFolderValues> $folders Узлы.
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
