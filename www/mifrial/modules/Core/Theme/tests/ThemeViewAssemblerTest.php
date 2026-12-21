<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Dto\ThemeState;
use Mifrial\Core\Theme\Service\ThemeViewAssembler;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use PHPUnit\Framework\TestCase;

final class ThemeViewAssemblerTest extends TestCase
{
    /**
     * JSON темы: точные ключи, ref, unix-времена и канонический seed.
     *
     * @return void
     */
    public function testThemeView(): void
    {
        $record = ThemeRecord::fromNormalized(ThemeFixtures::themeRow(12, 3, 'Тема', 100, 200));
        $view = (new ThemeViewAssembler())->assemble($record);

        self::assertSame(['id', 'ref', 'title', 'seeds', 'createdAt', 'updatedAt'], array_keys($view));
        self::assertSame(12, $view['id']);
        self::assertSame('user-12', $view['ref']);
        self::assertSame('Тема', $view['title']);
        self::assertSame(100, $view['createdAt']);
        self::assertSame(200, $view['updatedAt']);
        self::assertSame([
            'schemaVersion' => 1,
            'mode' => 'light',
            'primary' => '#BD1577',
            'surface' => '#FDF2F8',
            'secondary' => '#7B4BB7',
            'tint' => '#F9DCEC',
        ], $view['seeds']);
    }

    /**
     * Пустая карта страниц кодируется как `{}`, а не `[]`.
     *
     * @return void
     */
    public function testEmptyStateEncodesPageThemesAsObject(): void
    {
        $view = (new ThemeViewAssembler())->assembleState(new ThemeState([], null, []));

        self::assertInstanceOf(JsonObject::class, $view['pageThemes']);
        self::assertSame('[]', (string) json_encode($view['themes']));
        self::assertNull($view['defaultThemeRef']);
        self::assertSame('{"themes":[],"defaultThemeRef":null,"pageThemes":{}}', (string) json_encode($view));
    }

    /**
     * Карта страниц идёт в порядке записей и сохраняет значения.
     *
     * @return void
     */
    public function testStateWithPageThemesPreservesOrder(): void
    {
        $pages = [
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(1, 7, 'CardTable', 'orkhan')),
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(2, 7, 'UserProfile', 'user-12')),
        ];
        $record = ThemeRecord::fromNormalized(ThemeFixtures::themeRow(12, 7));
        $view = (new ThemeViewAssembler())->assembleState(new ThemeState([$record], 'user-12', $pages));

        self::assertSame('user-12', $view['defaultThemeRef']);
        self::assertCount(1, $view['themes']);
        self::assertInstanceOf(JsonObject::class, $view['pageThemes']);
        self::assertSame(
            ['CardTable' => 'orkhan', 'UserProfile' => 'user-12'],
            $view['pageThemes']->getMembers(),
        );
        self::assertSame(
            '{"CardTable":"orkhan","UserProfile":"user-12"}',
            (string) json_encode($view['pageThemes']),
        );
    }
}
