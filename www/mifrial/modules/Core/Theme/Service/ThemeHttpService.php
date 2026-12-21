<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Service;

use Mifrial\Core\Theme\Dto\Action\ClearPageThemeInput;
use Mifrial\Core\Theme\Dto\Action\CreateThemeInput;
use Mifrial\Core\Theme\Dto\Action\DeleteThemeInput;
use Mifrial\Core\Theme\Dto\Action\SetDefaultThemeInput;
use Mifrial\Core\Theme\Dto\Action\SetPageThemeInput;
use Mifrial\Core\Theme\Dto\Action\UpdateThemeInput;
use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeLimitException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии тем: актор, фасад, JSON.
 */
final class ThemeHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param IThemes $themes Фасад.
     * @param ThemeViewAssembler $viewAssembler JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IThemes $themes,
        private readonly ThemeViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Состояние тем актора.
     *
     * @return array<string, mixed> JSON состояния.
     *
     * @throws ThemeInvalidException Если строка битая.
     */
    public function getState(): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->viewAssembler->assembleState($this->themes->getState($actor));
    }

    /**
     * Создаёт тему актора.
     *
     * @param CreateThemeInput $input Поля.
     *
     * @return array<string, mixed> JSON темы.
     *
     * @throws ThemeDuplicateException Если название занято.
     * @throws ThemeInvalidException Если значения недопустимы.
     * @throws ThemeLimitException Если тема 21-я.
     */
    public function create(CreateThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $record = $this->themes->add($actor, NewTheme::fromNormalized([
            'title' => $input->title,
            'seeds' => $input->seeds,
        ]));

        return $this->viewAssembler->assemble($record);
    }

    /**
     * Меняет название и/или seed своей темы.
     *
     * @param UpdateThemeInput $input Поля.
     *
     * @return array<string, mixed> JSON темы.
     *
     * @throws ThemeDuplicateException Если название занято.
     * @throws ThemeInvalidException Если patch пуст или значения недопустимы.
     * @throws ThemeNotFoundException Если темы нет или она чужая.
     */
    public function update(UpdateThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $record = $this->themes->update($actor, $input->themeId, ThemePatch::fromNormalized([
            'title' => $input->title,
            'seeds' => $input->seeds,
        ]));

        return $this->viewAssembler->assemble($record);
    }

    /**
     * Удаляет свою тему и чистит её ссылки.
     *
     * @param DeleteThemeInput $input Тема.
     *
     * @return array{deleted: true, themeRef: string} Подтверждение.
     *
     * @throws ThemeNotFoundException Если темы нет или она чужая.
     */
    public function delete(DeleteThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->themes->delete($actor, $input->themeId);

        return ['deleted' => true, 'themeRef' => 'user-' . $input->themeId];
    }

    /**
     * Пишет тему по умолчанию.
     *
     * @param SetDefaultThemeInput $input Ссылка или null.
     *
     * @return array{defaultThemeRef: string|null} Записанная ссылка.
     *
     * @throws ThemeConflictException Если upsert проиграл гонку.
     * @throws ThemeInvalidException Если встроенная тема неизвестна или формат битый.
     * @throws ThemeNotFoundException Если пользовательской темы нет или она чужая.
     */
    public function setDefault(SetDefaultThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->themes->setDefault($actor, $input->themeRef);

        return ['defaultThemeRef' => $input->themeRef];
    }

    /**
     * Назначает тему странице.
     *
     * @param SetPageThemeInput $input Страница и ссылка.
     *
     * @return array{pageKey: string, themeRef: string} Записанная пара.
     *
     * @throws ThemeConflictException Если upsert проиграл гонку.
     * @throws ThemeInvalidException Если ключ страницы или ссылка недопустимы.
     * @throws ThemeNotFoundException Если пользовательской темы нет или она чужая.
     */
    public function setPageTheme(SetPageThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->themes->setPageTheme($actor, $input->pageKey, $input->themeRef);

        return ['pageKey' => $input->pageKey, 'themeRef' => $input->themeRef];
    }

    /**
     * Снимает тему страницы.
     *
     * @param ClearPageThemeInput $input Страница.
     *
     * @return array{pageKey: string, cleared: true} Подтверждение.
     *
     * @throws ThemeInvalidException Если ключ страницы недопустим.
     */
    public function clearPageTheme(ClearPageThemeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->themes->clearPageTheme($actor, $input->pageKey);

        return ['pageKey' => $input->pageKey, 'cleared' => true];
    }
}
