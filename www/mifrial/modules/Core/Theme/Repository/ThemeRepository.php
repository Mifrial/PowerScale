<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;
use Mifrial\Core\Theme\Repository\Support\ThemeWriteGuard;

/**
 * Строки `user_theme`: чтение аккаунта, владение и запись.
 */
final class ThemeRepository
{
    private readonly ThemeWriteGuard $writeGuard;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $themeRecords Строки `user_theme`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $themeRecords,
    ) {
        $this->writeGuard = new ThemeWriteGuard();
    }

    /**
     * Темы аккаунта по id ASC.
     *
     * @param int $userId Владелец.
     *
     * @return array<int, ThemeRecord> Темы.
     *
     * @throws ThemeInvalidException Если строка битая.
     */
    public function findByUser(int $userId): array
    {
        $rows = $this->themeRecords->getList(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId],
            'sort' => ['id' => 'asc'],
            'limit' => ThemeLimits::THEME_LIST_LIMIT,
        ]))->rows();

        return array_map(
            static fn (array $row): ThemeRecord => ThemeRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Число тем аккаунта.
     *
     * @param int $userId Владелец.
     *
     * @return int Количество.
     */
    public function countByUser(int $userId): int
    {
        return $this->themeRecords->getList(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId],
            'limit' => 1,
            'countTotal' => true,
        ]))->total() ?? 0;
    }

    /**
     * Своя тема по id; чужая неотличима от отсутствующей.
     *
     * @param int $themeId Id темы.
     * @param int $userId Владелец.
     *
     * @return ThemeRecord Тема.
     *
     * @throws ThemeNotFoundException Если строки нет или владелец другой.
     * @throws ThemeInvalidException Если строка битая.
     */
    public function getOwned(int $themeId, int $userId): ThemeRecord
    {
        $row = $this->themeRecords->getById($themeId);
        if ($row === null || (int) ($row['user_id'] ?? 0) !== $userId) {
            throw new ThemeNotFoundException();
        }

        return ThemeRecord::fromNormalized($row);
    }

    /**
     * Вставляет тему аккаунта и читает её обратно.
     *
     * @param NewTheme $theme Поля.
     * @param int $userId Владелец.
     * @param DateTime $now Момент.
     *
     * @return ThemeRecord Запись.
     *
     * @throws ThemeDuplicateException Если название занято.
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeNotFoundException Если строка не прочиталась.
     */
    public function add(NewTheme $theme, int $userId, DateTime $now): ThemeRecord
    {
        $themeId = $this->writeGuard->run(fn (): int => $this->themeRecords->add([
            'user_id' => $userId,
            'title' => $theme->getTitle()->toString(),
            'seeds' => $theme->getSeeds()->toArray(),
            'created_at' => $now,
            'updated_at' => $now,
        ]));
        if (!is_int($themeId)) {
            throw new ThemeInvalidException('Theme id is invalid');
        }

        return $this->getByIdOrFail($themeId);
    }

    /**
     * Обновляет переданные поля темы.
     *
     * @param ThemeRecord $record Текущая строка.
     * @param ThemePatch $patch Поля к записи.
     * @param DateTime $now Момент.
     *
     * @return ThemeRecord После записи.
     *
     * @throws ThemeDuplicateException Если новое название занято.
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeNotFoundException Если строки нет.
     */
    public function update(ThemeRecord $record, ThemePatch $patch, DateTime $now): ThemeRecord
    {
        $values = ['updated_at' => $now];
        if ($patch->getTitle() !== null) {
            $values['title'] = $patch->getTitle()->toString();
        }

        if ($patch->getSeeds() !== null) {
            $values['seeds'] = $patch->getSeeds()->toArray();
        }

        $this->writeGuard->run(function () use ($record, $values): mixed {
            $this->themeRecords->update($record->getId(), $values);

            return null;
        });

        return $this->getByIdOrFail($record->getId());
    }

    /**
     * Удаляет строку темы.
     *
     * @param int $themeId Id темы.
     *
     * @return void
     *
     * @throws ThemeNotFoundException Если строки нет.
     */
    public function delete(int $themeId): void
    {
        $this->writeGuard->run(function () use ($themeId): mixed {
            $this->themeRecords->delete($themeId);

            return null;
        });
    }

    /**
     * Строка по id.
     *
     * @param int $themeId Id темы.
     *
     * @return ThemeRecord|null Запись или null.
     *
     * @throws ThemeInvalidException Если строка битая.
     */
    private function getById(int $themeId): ?ThemeRecord
    {
        $row = $this->themeRecords->getById($themeId);

        return $row === null ? null : ThemeRecord::fromNormalized($row);
    }

    /**
     * Строка по id или доменная ошибка.
     *
     * @param int $themeId Id темы.
     *
     * @return ThemeRecord Запись.
     *
     * @throws ThemeNotFoundException Если строки нет.
     * @throws ThemeInvalidException Если строка битая.
     */
    private function getByIdOrFail(int $themeId): ThemeRecord
    {
        $record = $this->getById($themeId);
        if ($record === null) {
            throw new ThemeNotFoundException();
        }

        return $record;
    }
}
