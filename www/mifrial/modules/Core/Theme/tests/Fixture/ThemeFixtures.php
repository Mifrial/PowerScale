<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests\Fixture;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Общие данные тестов тем.
 */
final class ThemeFixtures
{
    /**
     * Валидный seed с опциональными цветами.
     *
     * @param string|null $secondary Дополнительный цвет.
     * @param string|null $tint Фон страницы.
     *
     * @return array<string, mixed> Seed.
     */
    public static function seeds(?string $secondary = '#7B4BB7', ?string $tint = '#F9DCEC'): array
    {
        $seeds = [
            'schemaVersion' => 1,
            'mode' => 'light',
            'primary' => '#BD1577',
            'surface' => '#FDF2F8',
        ];

        if ($secondary !== null) {
            $seeds['secondary'] = $secondary;
        }

        if ($tint !== null) {
            $seeds['tint'] = $tint;
        }

        return $seeds;
    }

    /**
     * Строка `user_theme` в том виде, в каком её отдаёт SmartTable.
     *
     * @param int $id Id темы.
     * @param int $userId Владелец.
     * @param string $title Название.
     * @param int $createdAt Unix создания.
     * @param int $updatedAt Unix обновления.
     *
     * @return array<string, mixed> Строка.
     */
    public static function themeRow(
        int $id = 1,
        int $userId = 1,
        string $title = 'Моя тема',
        int $createdAt = 1766000000,
        int $updatedAt = 1766000000,
    ): array {
        return [
            'id' => $id,
            'user_id' => $userId,
            'title' => $title,
            'seeds' => self::seeds(),
            'created_at' => DateTime::fromUnix($createdAt),
            'updated_at' => DateTime::fromUnix($updatedAt),
        ];
    }

    /**
     * Строка `user_theme_page` в том виде, в каком её отдаёт SmartTable.
     *
     * @param int $id Id строки.
     * @param int $userId Владелец.
     * @param string $pageKey Ключ страницы.
     * @param string $themeRef Ссылка на тему.
     * @param int $updatedAt Unix обновления.
     *
     * @return array<string, mixed> Строка.
     */
    public static function pageRow(
        int $id = 1,
        int $userId = 1,
        string $pageKey = 'CardTable',
        string $themeRef = 'fairy',
        int $updatedAt = 1766000000,
    ): array {
        return [
            'id' => $id,
            'user_id' => $userId,
            'page_key' => $pageKey,
            'theme_ref' => $themeRef,
            'updated_at' => DateTime::fromUnix($updatedAt),
        ];
    }

    /**
     * Актор для сценариев сервиса.
     *
     * @param int $userId Учётка.
     * @param bool $hasBypass Обход ACL.
     *
     * @return RequestActor Актор.
     */
    public static function actor(int $userId = 1, bool $hasBypass = false): RequestActor
    {
        return new RequestActor($userId, [], $hasBypass);
    }
}
