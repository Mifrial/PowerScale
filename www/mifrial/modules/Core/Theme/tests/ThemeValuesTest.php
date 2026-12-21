<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Theme\Constant\BuiltinThemeRefs;
use Mifrial\Core\Theme\Enum\ThemeMode;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemePageKey;
use Mifrial\Core\Theme\Value\ThemeRef;
use Mifrial\Core\Theme\Value\ThemeTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeValuesTest extends TestCase
{
    /**
     * Все встроенные ключи проходят как встроенные ссылки.
     *
     * @return void
     */
    public function testBuiltInRefsPass(): void
    {
        self::assertSame(['fairy', 'shasui', 'ice-kingdom', 'gobus', 'orkhan'], BuiltinThemeRefs::LIST);
        foreach (BuiltinThemeRefs::LIST as $builtinRef) {
            $themeRef = ThemeRef::fromString($builtinRef);
            self::assertSame($builtinRef, $themeRef->toString());
            self::assertTrue($themeRef->isBuiltIn());
            self::assertFalse($themeRef->isUser());
            self::assertNull($themeRef->getUserId());
        }
    }

    /**
     * Пользовательские ссылки несут id владельца.
     *
     * @return void
     */
    public function testUserRefsPass(): void
    {
        $first = ThemeRef::fromString('user-1');
        self::assertTrue($first->isUser());
        self::assertFalse($first->isBuiltIn());
        self::assertSame(1, $first->getUserId());

        $large = ThemeRef::fromString('user-999');
        self::assertSame(999, $large->getUserId());
    }

    /**
     * Битые и зарезервированные ссылки отвергаются.
     *
     * @param string $themeRef Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidRefProvider')]
    public function testInvalidRefsAreRejected(string $themeRef): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemeRef::fromString($themeRef);
    }

    /**
     * tryFromString не бросает на битой ссылке.
     *
     * @return void
     */
    public function testTryFromStringReturnsNullForInvalidRef(): void
    {
        self::assertNull(ThemeRef::tryFromString('user-0'));
        self::assertNull(ThemeRef::tryFromString('system'));
        self::assertSame('fairy', ThemeRef::tryFromString('fairy')?->toString());
    }

    /**
     * Синтаксис встроенной ссылки не проверяет членство в реестре.
     *
     * @return void
     */
    public function testUnknownBuiltInSyntaxPassesValue(): void
    {
        foreach (['light', 'dark', 'unknown-theme'] as $themeRef) {
            $value = ThemeRef::fromString($themeRef);
            self::assertTrue($value->isBuiltIn());
            self::assertSame($themeRef, $value->toString());
        }
    }

    /**
     * Ключ страницы принимает только route.name-формат.
     *
     * @return void
     */
    public function testPageKeyAcceptsRouteNames(): void
    {
        foreach (['CardTable', 'UserProfile', 'A', 'A1'] as $pageKey) {
            self::assertSame($pageKey, ThemePageKey::fromString($pageKey)->toString());
        }
    }

    /**
     * Ключ страницы отвергает дефисы, подчёркивания, цифру в начале и пустоту.
     *
     * @param string $pageKey Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidPageKeyProvider')]
    public function testPageKeyRejectsInvalidValues(string $pageKey): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemePageKey::fromString($pageKey);
    }

    /**
     * tryFromString ключа страницы.
     *
     * @return void
     */
    public function testPageKeyTryFromString(): void
    {
        self::assertNull(ThemePageKey::tryFromString('card-table'));
        self::assertSame('CardTable', ThemePageKey::tryFromString('CardTable')?->toString());
    }

    /**
     * Название обрезается и проверяет длину в символах UTF-8.
     *
     * @return void
     */
    public function testTitleTrimsAndCountsUtf8(): void
    {
        self::assertSame('Моя тема', ThemeTitle::fromString('  Моя тема  ')->toString());
        self::assertSame(
            str_repeat('я', 255),
            ThemeTitle::fromString(str_repeat('я', 255))->toString(),
        );
    }

    /**
     * Пустое, слишком длинное и не-UTF-8 название отвергается.
     *
     * @param string $title Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidTitleProvider')]
    public function testTitleRejectsInvalidValues(string $title): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemeTitle::fromString($title);
    }

    /**
     * Режим ограничен light/dark.
     *
     * @return void
     */
    public function testModeOnlyLightAndDark(): void
    {
        self::assertSame(ThemeMode::Light, ThemeMode::tryFrom('light'));
        self::assertSame(ThemeMode::Dark, ThemeMode::tryFrom('dark'));
        self::assertNull(ThemeMode::tryFrom('system'));
        self::assertSame('light', ThemeMode::Light->value);
        self::assertSame('dark', ThemeMode::Dark->value);
    }

    /**
     * Недопустимые ссылки.
     *
     * @return array<string, array{0: string}> Наборы.
     */
    public static function invalidRefProvider(): array
    {
        return [
            'user zero' => ['user-0'],
            'user leading zero' => ['user-01'],
            'user empty id' => ['user-'],
            'user non digit' => ['user-1x'],
            'user int overflow' => ['user-999999999999999999999'],
            'system' => ['system'],
            'uppercase' => ['Fairy'],
            'empty' => [''],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    /**
     * Недопустимые ключи страниц.
     *
     * @return array<string, array{0: string}> Наборы.
     */
    public static function invalidPageKeyProvider(): array
    {
        return [
            'hyphen' => ['card-table'],
            'underscore' => ['Card_Table'],
            'digit first' => ['1Card'],
            'empty' => [''],
            'too long' => [str_repeat('A', 65)],
        ];
    }

    /**
     * Недопустимые названия.
     *
     * @return array<string, array{0: string}> Наборы.
     */
    public static function invalidTitleProvider(): array
    {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'too long' => [str_repeat('a', 256)],
            'invalid utf8' => ["\xC3\x28"],
        ];
    }
}
