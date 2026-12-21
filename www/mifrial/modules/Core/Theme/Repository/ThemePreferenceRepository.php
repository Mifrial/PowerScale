<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;
use Mifrial\Core\Theme\Repository\Support\ThemeWriteGuard;

/**
 * Одна строка `user_theme_preference` на аккаунт с LWW-upsert.
 */
final class ThemePreferenceRepository
{
    private readonly ThemeWriteGuard $writeGuard;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $preferenceRecords Строки `user_theme_preference`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $preferenceRecords,
    ) {
        $this->writeGuard = new ThemeWriteGuard();
    }

    /**
     * Тема по умолчанию или null.
     *
     * @param int $userId Владелец.
     *
     * @return string|null Ссылка или null.
     */
    public function findRef(int $userId): ?string
    {
        $row = $this->preferenceRecords->getUnique(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId],
            'limit' => 1,
            'select' => ['default_theme_ref'],
        ]));
        if ($row === null) {
            return null;
        }

        $themeRef = $row['default_theme_ref'] ?? null;

        return is_string($themeRef) ? $themeRef : null;
    }

    /**
     * Безусловно пишет тему по умолчанию, создавая строку при необходимости.
     *
     * @param int $userId Владелец.
     * @param string|null $themeRef Ссылка или null.
     * @param DateTime $now Момент.
     *
     * @return void
     *
     * @throws ThemeConflictException Если upsert не удался после попыток.
     * @throws ThemeInvalidException Если значения недопустимы.
     */
    public function save(int $userId, ?string $themeRef, DateTime $now): void
    {
        for ($attempt = 1; $attempt <= ThemeLimits::UPSERT_ATTEMPTS; $attempt++) {
            $row = $this->findRow($userId);
            if ($row !== null) {
                $this->writeGuard->run(function () use ($row, $themeRef, $now): mixed {
                    $this->preferenceRecords->update((int) $row['id'], [
                        'default_theme_ref' => $themeRef,
                        'updated_at' => $now,
                    ]);

                    return null;
                });

                return;
            }

            if ($themeRef === null) {
                return;
            }

            try {
                $this->writeGuard->run(function () use ($userId, $themeRef, $now): mixed {
                    $this->preferenceRecords->add([
                        'user_id' => $userId,
                        'default_theme_ref' => $themeRef,
                        'updated_at' => $now,
                    ]);

                    return null;
                });

                return;
            } catch (ThemeDuplicateException $exception) {
                if ($attempt === ThemeLimits::UPSERT_ATTEMPTS) {
                    throw new ThemeConflictException($exception);
                }
            }
        }
    }

    /**
     * Сбрасывает ссылку, если она указывает на удаляемую тему.
     *
     * @param int $userId Владелец.
     * @param string $themeRef Удаляемая ссылка.
     * @param DateTime $now Момент.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeNotFoundException Если строки нет.
     */
    public function clearRef(int $userId, string $themeRef, DateTime $now): void
    {
        $row = $this->findRow($userId);
        if ($row === null || ($row['default_theme_ref'] ?? null) !== $themeRef) {
            return;
        }

        $this->writeGuard->run(function () use ($row, $now): mixed {
            $this->preferenceRecords->update((int) $row['id'], [
                'default_theme_ref' => null,
                'updated_at' => $now,
            ]);

            return null;
        });
    }

    /**
     * Строка настроек аккаунта.
     *
     * @param int $userId Владелец.
     *
     * @return array<string, mixed>|null Строка или null.
     */
    private function findRow(int $userId): ?array
    {
        return $this->preferenceRecords->getUnique(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId],
            'limit' => 1,
            'select' => ['id', 'default_theme_ref'],
        ]));
    }
}
