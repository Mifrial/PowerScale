<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Interface\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Dto\ThemeState;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeLimitException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;

/**
 * Публичный фасад тем аккаунта.
 */
interface IThemes
{
    /**
     * Состояние тем актора.
     *
     * @param RequestActor $actor Актор.
     *
     * @return ThemeState Снимок состояния.
     */
    public function getState(RequestActor $actor): ThemeState;

    /**
     * Создаёт тему актора.
     *
     * @param RequestActor $actor Актор.
     * @param NewTheme $theme Поля.
     *
     * @return ThemeRecord Запись.
     *
     * @throws ThemeDuplicateException Если название занято.
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeLimitException Если тема 21-я.
     */
    public function add(RequestActor $actor, NewTheme $theme): ThemeRecord;

    /**
     * Меняет название и/или seed своей темы.
     *
     * @param RequestActor $actor Актор.
     * @param int $themeId Тема.
     * @param ThemePatch $patch Поля.
     *
     * @return ThemeRecord После записи.
     *
     * @throws ThemeDuplicateException Если название занято.
     * @throws ThemeInvalidException Если patch пуст или значения недопустимы.
     * @throws ThemeNotFoundException Если темы нет или она чужая.
     */
    public function update(RequestActor $actor, int $themeId, ThemePatch $patch): ThemeRecord;

    /**
     * Удаляет свою тему и чистит её ссылки.
     *
     * @param RequestActor $actor Актор.
     * @param int $themeId Тема.
     *
     * @return void
     *
     * @throws ThemeNotFoundException Если темы нет или она чужая.
     */
    public function delete(RequestActor $actor, int $themeId): void;

    /**
     * Пишет тему по умолчанию: встроенную, свою или null.
     *
     * @param RequestActor $actor Актор.
     * @param string|null $themeRef Ссылка или null.
     *
     * @return void
     *
     * @throws ThemeConflictException Если upsert проиграл гонку.
     * @throws ThemeInvalidException Если встроенная тема неизвестна или формат битый.
     * @throws ThemeNotFoundException Если пользовательской темы нет или она чужая.
     */
    public function setDefault(RequestActor $actor, ?string $themeRef): void;

    /**
     * Назначает тему странице.
     *
     * @param RequestActor $actor Актор.
     * @param string $pageKey Ключ страницы.
     * @param string $themeRef Ссылка на тему.
     *
     * @return void
     *
     * @throws ThemeConflictException Если upsert проиграл гонку.
     * @throws ThemeInvalidException Если ключ страницы или ссылка недопустимы.
     * @throws ThemeNotFoundException Если пользовательской темы нет или она чужая.
     */
    public function setPageTheme(RequestActor $actor, string $pageKey, string $themeRef): void;

    /**
     * Снимает тему страницы; отсутствие назначения не ошибка.
     *
     * @param RequestActor $actor Актор.
     * @param string $pageKey Ключ страницы.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если ключ страницы недопустим.
     */
    public function clearPageTheme(RequestActor $actor, string $pageKey): void;
}
