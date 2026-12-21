<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Service;

use Mifrial\Core\Theme\Constant\BuiltinThemeRefs;
use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Value\ThemeRef;

/**
 * Отбрасывает ссылки на неизвестные встроенные и чужие пользовательские темы.
 */
final class ThemeStateSanitizer
{
    /**
     * Оставляет известную тему по умолчанию.
     *
     * @param string|null $ref Сохранённая ссылка.
     * @param array<string, true> $ownedRefs Ссылки тем аккаунта.
     *
     * @return string|null Каноническая ссылка или null.
     */
    public static function sanitizeDefaultRef(?string $ref, array $ownedRefs): ?string
    {
        if ($ref === null) {
            return null;
        }

        $themeRef = ThemeRef::tryFromString($ref);
        if ($themeRef === null || !self::isKnown($themeRef, $ownedRefs)) {
            return null;
        }

        return $themeRef->toString();
    }

    /**
     * Оставляет назначения страниц на известные темы.
     *
     * @param array<int, ThemePageRecord> $records Назначения из БД.
     * @param array<string, true> $ownedRefs Ссылки тем аккаунта.
     *
     * @return array<int, ThemePageRecord> Пригодные назначения в исходном порядке.
     */
    public static function sanitizePageRecords(array $records, array $ownedRefs): array
    {
        $sanitizedRecords = [];
        foreach ($records as $record) {
            $themeRef = ThemeRef::fromString($record->getThemeRef());
            if (self::isKnown($themeRef, $ownedRefs)) {
                $sanitizedRecords[] = $record;
            }
        }

        return $sanitizedRecords;
    }

    /**
     * Известна ли ссылка: встроенная из реестра или своя пользовательская.
     *
     * @param ThemeRef $themeRef Ссылка.
     * @param array<string, true> $ownedRefs Ссылки тем аккаунта.
     *
     * @return bool true, если ссылку можно отдать.
     */
    private static function isKnown(ThemeRef $themeRef, array $ownedRefs): bool
    {
        if ($themeRef->isUser()) {
            return isset($ownedRefs[$themeRef->toString()]);
        }

        return BuiltinThemeRefs::contains($themeRef->toString());
    }
}
