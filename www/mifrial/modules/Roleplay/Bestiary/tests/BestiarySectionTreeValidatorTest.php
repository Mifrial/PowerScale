<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Service\BestiarySectionTreeValidator;
use PHPUnit\Framework\TestCase;

/**
 * Ограничения дерева разделов пака.
 */
final class BestiarySectionTreeValidatorTest extends TestCase
{
    /**
     * Корень и ребёнок проходят проверку.
     *
     * @return void
     */
    public function testValidTree(): void
    {
        $sections = (new BestiarySectionTreeValidator())->validate([
            ['code' => 'a', 'name' => 'A', 'parentCode' => null],
            ['code' => 'b', 'name' => 'B', 'parentCode' => 'a'],
        ]);

        self::assertCount(2, $sections);
        self::assertSame('b', $sections[1]->code);
        self::assertSame('a', $sections[1]->parentCode);
    }

    /**
     * Повтор кода отклоняется.
     *
     * @return void
     */
    public function testDuplicateCode(): void
    {
        $this->expectException(BestiaryInvalidException::class);
        (new BestiarySectionTreeValidator())->validate([
            ['code' => 'a', 'name' => 'A'],
            ['code' => 'a', 'name' => 'B'],
        ]);
    }

    /**
     * Неизвестный родитель отклоняется.
     *
     * @return void
     */
    public function testUnknownParent(): void
    {
        $this->expectException(BestiaryInvalidException::class);
        (new BestiarySectionTreeValidator())->validate([
            ['code' => 'a', 'name' => 'A', 'parentCode' => 'missing'],
        ]);
    }

    /**
     * Цикл отклоняется.
     *
     * @return void
     */
    public function testCycle(): void
    {
        $this->expectException(BestiaryInvalidException::class);
        (new BestiarySectionTreeValidator())->validate([
            ['code' => 'a', 'name' => 'A', 'parentCode' => 'b'],
            ['code' => 'b', 'name' => 'B', 'parentCode' => 'a'],
        ]);
    }

    /**
     * Глубина больше пяти отклоняется.
     *
     * @return void
     */
    public function testDepthLimit(): void
    {
        $sections = [];
        for ($i = 0; $i < 7; $i++) {
            $sections[] = [
                'code' => 's' . $i,
                'name' => 'S' . $i,
                'parentCode' => $i === 0 ? null : 's' . ($i - 1),
            ];
        }

        $this->expectException(BestiaryInvalidException::class);
        (new BestiarySectionTreeValidator())->validate($sections);
    }
}
