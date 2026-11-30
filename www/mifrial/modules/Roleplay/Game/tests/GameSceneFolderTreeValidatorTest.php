<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameSceneFolderNormalizer;
use Mifrial\Roleplay\Game\Service\GameSceneFolderTreeValidator;
use PHPUnit\Framework\TestCase;

/**
 * Валидация дерева папок сцен.
 */
final class GameSceneFolderTreeValidatorTest extends TestCase
{
    /**
     * Дерево с корнем '' проходит и нормализует коды.
     *
     * @return void
     */
    public function testValidTree(): void
    {
        $values = (new GameSceneFolderTreeValidator(new GameSceneFolderNormalizer()))->validate([
            ['code' => ' Goroda ', 'name' => 'Города', 'parentCode' => ''],
            ['code' => 'Tavern', 'name' => 'Трактир', 'parentCode' => 'goroda'],
        ]);

        self::assertSame(['goroda', 'tavern'], array_column($values, 'code'));
        self::assertSame(['', 'goroda'], array_column($values, 'parentCode'));
    }

    /**
     * Неизвестный родитель и дубли кодов отвергаются.
     *
     * @return void
     */
    public function testRejectsUnknownParentAndDuplicate(): void
    {
        $validator = new GameSceneFolderTreeValidator(new GameSceneFolderNormalizer());
        foreach ([
            [['code' => 'a', 'name' => 'A', 'parentCode' => 'нет']],
            [['code' => 'a', 'name' => 'A'], ['code' => 'a', 'name' => 'B']],
        ] as $tree) {
            try {
                $validator->validate($tree);
                self::fail('Expected INVALID_PARAMS');
            } catch (ActionException $exception) {
                self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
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
        $validator = new GameSceneFolderTreeValidator(new GameSceneFolderNormalizer());
        $cycle = [
            ['code' => 'a', 'name' => 'A', 'parentCode' => 'b'],
            ['code' => 'b', 'name' => 'B', 'parentCode' => 'a'],
        ];
        foreach ([$cycle, $this->deepTree()] as $tree) {
            try {
                $validator->validate($tree);
                self::fail('Expected INVALID_PARAMS');
            } catch (ActionException $exception) {
                self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
            }
        }
    }

    /**
     * @return array<int, array<string, string>>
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
