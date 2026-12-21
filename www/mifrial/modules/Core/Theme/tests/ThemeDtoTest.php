<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeDtoTest extends TestCase
{
    /**
     * NewTheme требует title и seeds.
     *
     * @return void
     */
    public function testNewThemeRequiresTitleAndSeeds(): void
    {
        $newTheme = NewTheme::fromNormalized([
            'title' => '  Моя тема  ',
            'seeds' => ThemeFixtures::seeds(),
        ]);
        self::assertSame('Моя тема', $newTheme->getTitle()->toString());
        self::assertSame('#BD1577', $newTheme->getSeeds()->toArray()['primary']);
    }

    /**
     * NewTheme отвергает неполный набор.
     *
     * @param mixed $values Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidNewThemeProvider')]
    public function testNewThemeRejectsInvalidValues(mixed $values): void
    {
        $this->expectException(ThemeInvalidException::class);
        NewTheme::fromNormalized($values);
    }

    /**
     * Patch различает отсутствие поля, null и значение.
     *
     * @return void
     */
    public function testPatchFieldsAndEmpty(): void
    {
        self::assertTrue(ThemePatch::fromNormalized([])->isEmpty());
        self::assertTrue(ThemePatch::fromNormalized(['title' => null, 'seeds' => null])->isEmpty());

        $titleOnly = ThemePatch::fromNormalized(['title' => ' Новое ']);
        self::assertFalse($titleOnly->isEmpty());
        self::assertSame('Новое', $titleOnly->getTitle()?->toString());
        self::assertNull($titleOnly->getSeeds());

        $seedsOnly = ThemePatch::fromNormalized(['seeds' => ThemeFixtures::seeds(null, null)]);
        self::assertFalse($seedsOnly->isEmpty());
        self::assertNull($seedsOnly->getTitle());
        self::assertNotNull($seedsOnly->getSeeds());

        $both = ThemePatch::fromNormalized(['title' => 'T', 'seeds' => ThemeFixtures::seeds()]);
        self::assertNotNull($both->getTitle());
        self::assertNotNull($both->getSeeds());
    }

    /**
     * Patch отвергает не-объект и мусорные типы.
     *
     * @param mixed $values Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidPatchProvider')]
    public function testPatchRejectsInvalidValues(mixed $values): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemePatch::fromNormalized($values);
    }

    /**
     * Не-массив отвергается доменной ошибкой, а не TypeError.
     *
     * @return void
     */
    public function testNonArrayIsDomainError(): void
    {
        foreach ([NewTheme::class, ThemePatch::class] as $dtoClass) {
            try {
                $dtoClass::fromNormalized('x');
                self::fail($dtoClass . ' must reject a string');
            } catch (ThemeInvalidException $exception) {
                self::assertSame('THEME_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * ThemeRecord собирается из полного набора.
     *
     * @return void
     */
    public function testThemeRecordFromFullRow(): void
    {
        $record = ThemeRecord::fromNormalized(ThemeFixtures::themeRow(12, 3, 'Тема'));
        self::assertSame(12, $record->getId());
        self::assertSame(3, $record->getUserId());
        self::assertSame('Тема', $record->getTitle());
        self::assertSame('user-12', $record->getRef());
        self::assertSame(1766000000, $record->getCreatedAt()->toUnix());
        self::assertSame(1766000000, $record->getUpdatedAt()->toUnix());
        self::assertSame('#BD1577', $record->getSeeds()->toArray()['primary']);
    }

    /**
     * ThemeRecord падает на неполной и битой строке.
     *
     * @param array<string, mixed> $row Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidThemeRowProvider')]
    public function testThemeRecordRejectsInvalidRow(array $row): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemeRecord::fromNormalized($row);
    }

    /**
     * ThemePageRecord собирается из полного набора.
     *
     * @return void
     */
    public function testThemePageRecordFromFullRow(): void
    {
        $record = ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(5, 7, 'CardTable', 'orkhan'));
        self::assertSame(5, $record->getId());
        self::assertSame(7, $record->getUserId());
        self::assertSame('CardTable', $record->getPageKey());
        self::assertSame('orkhan', $record->getThemeRef());
        self::assertSame(1766000000, $record->getUpdatedAt()->toUnix());
    }

    /**
     * ThemePageRecord падает на неполной и битой строке.
     *
     * @param array<string, mixed> $row Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidPageRowProvider')]
    public function testThemePageRecordRejectsInvalidRow(array $row): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemePageRecord::fromNormalized($row);
    }

    /**
     * В SmartTable уходят скаляры, а не value-объекты.
     *
     * @return void
     */
    public function testSmartTableGetsScalars(): void
    {
        $newTheme = NewTheme::fromNormalized(['title' => 'T', 'seeds' => ThemeFixtures::seeds()]);
        self::assertIsString($newTheme->getTitle()->toString());
        self::assertIsArray($newTheme->getSeeds()->toArray());
    }

    /**
     * Неполные NewTheme.
     *
     * @return array<string, array{0: mixed}> Наборы.
     */
    public static function invalidNewThemeProvider(): array
    {
        return [
            'empty' => [[]],
            'title only' => [['title' => 'T']],
            'seeds only' => [['seeds' => ThemeFixtures::seeds()]],
            'title int' => [['title' => 1, 'seeds' => ThemeFixtures::seeds()]],
            'seeds string' => [['title' => 'T', 'seeds' => 'x']],
            'string' => ['x'],
            'null' => [null],
        ];
    }

    /**
     * Мусорные Patch.
     *
     * @return array<string, array{0: mixed}> Наборы.
     */
    public static function invalidPatchProvider(): array
    {
        return [
            'string' => ['x'],
            'null' => [null],
            'title int' => [['title' => 1]],
            'seeds string' => [['seeds' => 'x']],
        ];
    }

    /**
     * Битые строки темы.
     *
     * @return array<string, array{0: array<string, mixed>}> Наборы.
     */
    public static function invalidThemeRowProvider(): array
    {
        $row = ThemeFixtures::themeRow();

        $withoutTitle = $row;
        unset($withoutTitle['title']);

        $brokenSeeds = $row;
        $brokenSeeds['seeds'] = ['mode' => 'light'];

        $wrongDate = $row;
        $wrongDate['created_at'] = 1766000000;

        return [
            'missing title' => [$withoutTitle],
            'broken seeds' => [$brokenSeeds],
            'date is not DateTime' => [$wrongDate],
        ];
    }

    /**
     * Битые строки назначения.
     *
     * @return array<string, array{0: array<string, mixed>}> Наборы.
     */
    public static function invalidPageRowProvider(): array
    {
        $row = ThemeFixtures::pageRow();

        $badPageKey = $row;
        $badPageKey['page_key'] = 'card-table';

        $badRef = $row;
        $badRef['theme_ref'] = 'user-0';

        $missingUser = $row;
        unset($missingUser['user_id']);

        return [
            'bad page key' => [$badPageKey],
            'bad theme ref' => [$badRef],
            'missing user' => [$missingUser],
        ];
    }
}
