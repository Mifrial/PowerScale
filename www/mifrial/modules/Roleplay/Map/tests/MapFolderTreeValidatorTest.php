<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapFolderNormalizer;
use Mifrial\Roleplay\Map\Service\MapFolderTreeValidator;
use PHPUnit\Framework\TestCase;

/**
 * Валидация дерева папок библиотеки карт.
 */
final class MapFolderTreeValidatorTest extends TestCase
{
    /**
     * Дерево с корнем '' проходит и нормализует коды и видимость.
     *
     * @return void
     */
    public function testValidTree(): void
    {
        $values = (new MapFolderTreeValidator(new MapFolderNormalizer()))->validate([
            ['code' => ' Goroda ', 'name' => 'Города', 'parentCode' => '', 'visibility' => 'public'],
            ['code' => 'Tavern', 'name' => 'Трактир', 'parentCode' => 'goroda', 'visibility' => 'private'],
        ]);

        self::assertSame(['goroda', 'tavern'], array_column($values, 'code'));
        self::assertSame(['', 'goroda'], array_column($values, 'parentCode'));
        self::assertSame(['public', 'private'], array_column($values, 'visibility'));
    }

    /**
     * Неизвестный родитель, дубли кодов и неверная видимость отвергаются.
     *
     * @return void
     */
    public function testRejectsUnknownParentDuplicateAndVisibility(): void
    {
        $validator = new MapFolderTreeValidator(new MapFolderNormalizer());
        foreach ([
            [['code' => 'a', 'name' => 'A', 'parentCode' => 'нет']],
            [['code' => 'a', 'name' => 'A'], ['code' => 'a', 'name' => 'B']],
            [['code' => 'a', 'name' => 'A', 'visibility' => 'secret']],
        ] as $tree) {
            try {
                $validator->validate($tree);
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Цикл и глубина больше пяти уровней отвергаются.
     *
     * @return void
     */
    public function testRejectsCycleAndDeepTree(): void
    {
        $validator = new MapFolderTreeValidator(new MapFolderNormalizer());
        $cycle = [
            ['code' => 'a', 'name' => 'A', 'parentCode' => 'b'],
            ['code' => 'b', 'name' => 'B', 'parentCode' => 'a'],
        ];
        foreach ([$cycle, $this->deepTree()] as $tree) {
            try {
                $validator->validate($tree);
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Дерево из шести уровней.
     *
     * @return array<int, array<string, string>> Узлы.
     */
    private function deepTree(): array
    {
        $tree = [];
        for ($level = 1; $level <= 6; $level++) {
            $tree[] = [
                'code' => 'level' . $level,
                'name' => 'Уровень ' . $level,
                'parentCode' => $level === 1 ? '' : 'level' . ($level - 1),
            ];
        }

        return $tree;
    }
}
