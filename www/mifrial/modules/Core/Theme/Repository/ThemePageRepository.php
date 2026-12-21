<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;
use Mifrial\Core\Theme\Repository\Support\ThemeWriteGuard;

/**
 * Строки `user_theme_page`: страничное чтение, LWW-upsert и чистка ссылок.
 */
final class ThemePageRepository
{
    private readonly ThemeWriteGuard $writeGuard;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $pageRecords Строки `user_theme_page`.
     * @param int $pageChunk Размер страницы чтения.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если размер страницы меньше единицы.
     */
    public function __construct(
        private readonly IOpenedRecords $pageRecords,
        private readonly int $pageChunk = ThemeLimits::PAGE_READ_CHUNK,
    ) {
        if ($pageChunk < 1) {
            throw new ThemeInvalidException('Theme page chunk is invalid');
        }

        $this->writeGuard = new ThemeWriteGuard();
    }

    /**
     * Все назначения аккаунта по page_key ASC, страницами.
     *
     * @param int $userId Владелец.
     *
     * @return array<int, ThemePageRecord> Назначения.
     *
     * @throws ThemeInvalidException Если строка битая.
     */
    public function findByUser(int $userId): array
    {
        $records = [];
        $offset = 0;
        do {
            $rows = $this->pageRecords->getList(ListQuery::fromOptions([
                'filter' => ['user_id' => $userId],
                'sort' => ['page_key' => 'asc'],
                'limit' => $this->pageChunk,
                'offset' => $offset,
            ]))->rows();

            foreach ($rows as $row) {
                $records[] = ThemePageRecord::fromNormalized($row);
            }

            $offset += $this->pageChunk;
        } while (count($rows) === $this->pageChunk);

        return $records;
    }

    /**
     * Безусловно пишет тему страницы через upsert.
     *
     * @param int $userId Владелец.
     * @param string $pageKey Ключ страницы.
     * @param string $themeRef Ссылка на тему.
     * @param DateTime $now Момент.
     *
     * @return void
     *
     * @throws ThemeConflictException Если upsert не удался после попыток.
     * @throws ThemeInvalidException Если значения недопустимы.
     */
    public function set(int $userId, string $pageKey, string $themeRef, DateTime $now): void
    {
        for ($attempt = 1; $attempt <= ThemeLimits::UPSERT_ATTEMPTS; $attempt++) {
            $row = $this->findRow($userId, $pageKey);
            if ($row !== null) {
                $this->writeGuard->run(function () use ($row, $themeRef, $now): mixed {
                    $this->pageRecords->update((int) $row['id'], [
                        'theme_ref' => $themeRef,
                        'updated_at' => $now,
                    ]);

                    return null;
                });

                return;
            }

            try {
                $this->writeGuard->run(function () use ($userId, $pageKey, $themeRef, $now): mixed {
                    $this->pageRecords->add([
                        'user_id' => $userId,
                        'page_key' => $pageKey,
                        'theme_ref' => $themeRef,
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
     * Удаляет назначение страницы; отсутствие строки не ошибка.
     *
     * @param int $userId Владелец.
     * @param string $pageKey Ключ страницы.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeNotFoundException Если строка исчезла между чтением и удалением.
     */
    public function deleteByPage(int $userId, string $pageKey): void
    {
        $row = $this->findRow($userId, $pageKey);
        if ($row === null) {
            return;
        }

        $this->writeGuard->run(function () use ($row): mixed {
            $this->pageRecords->delete((int) $row['id']);

            return null;
        });
    }

    /**
     * Удаляет все назначения на ссылку пачками до пустого результата.
     *
     * @param int $userId Владелец.
     * @param string $themeRef Ссылка на тему.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeNotFoundException Если строка исчезла между чтением и удалением.
     */
    public function deleteByThemeRef(int $userId, string $themeRef): void
    {
        do {
            $rows = $this->pageRecords->getList(ListQuery::fromOptions([
                'filter' => ['user_id' => $userId, 'theme_ref' => $themeRef],
                'sort' => ['id' => 'asc'],
                'limit' => $this->pageChunk,
            ]))->rows();

            foreach ($rows as $row) {
                $this->writeGuard->run(function () use ($row): mixed {
                    $this->pageRecords->delete((int) $row['id']);

                    return null;
                });
            }
        } while ($rows !== []);
    }

    /**
     * Id строки назначения.
     *
     * @param int $userId Владелец.
     * @param string $pageKey Ключ страницы.
     *
     * @return array<string, mixed>|null Строка с id или null.
     */
    private function findRow(int $userId, string $pageKey): ?array
    {
        return $this->pageRecords->getUnique(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId, 'page_key' => $pageKey],
            'limit' => 1,
            'select' => ['id'],
        ]));
    }
}
