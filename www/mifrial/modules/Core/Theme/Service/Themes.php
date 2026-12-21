<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\Theme\Constant\BuiltinThemeRefs;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Dto\ThemeState;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeLimitException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Repository\ThemePageRepository;
use Mifrial\Core\Theme\Repository\ThemePreferenceRepository;
use Mifrial\Core\Theme\Repository\ThemeRepository;
use Mifrial\Core\Theme\Value\ThemePageKey;
use Mifrial\Core\Theme\Value\ThemeRef;

/**
 * Сценарии тем: только свой аккаунт, лимит, ссылки и LWW.
 */
final class Themes implements IThemes
{
    /**
     * Создаёт фасад.
     *
     * @param ISmartTableGateway $gateway Шлюз таблиц для транзакций.
     * @param ThemeRepository $themeRepository Строки тем.
     * @param ThemePreferenceRepository $preferenceRepository Настройки аккаунта.
     * @param ThemePageRepository $pageRepository Назначения страниц.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $gateway,
        private readonly ThemeRepository $themeRepository,
        private readonly ThemePreferenceRepository $preferenceRepository,
        private readonly ThemePageRepository $pageRepository,
    ) {
    }

    /**
     * Состояние тем актора.
     *
     * @param RequestActor $actor Актор.
     *
     * @return ThemeState Снимок состояния.
     *
     * @throws ThemeInvalidException Если строка битая.
     */
    public function getState(RequestActor $actor): ThemeState
    {
        $userId = $actor->getUserId();
        $themes = $this->themeRepository->findByUser($userId);
        $ownedRefs = [];
        foreach ($themes as $theme) {
            $ownedRefs[$theme->getRef()] = true;
        }

        return new ThemeState(
            $themes,
            ThemeStateSanitizer::sanitizeDefaultRef($this->preferenceRepository->findRef($userId), $ownedRefs),
            ThemeStateSanitizer::sanitizePageRecords($this->pageRepository->findByUser($userId), $ownedRefs),
        );
    }

    /**
     * Создаёт тему актора с проверкой лимита в транзакции.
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
    public function add(RequestActor $actor, NewTheme $theme): ThemeRecord
    {
        $result = $this->gateway->transaction(function () use ($actor, $theme): ThemeRecord {
            if (
                $this->themeRepository->countByUser($actor->getUserId())
                >= ThemeLimits::MAX_THEMES_PER_USER
            ) {
                throw new ThemeLimitException();
            }

            return $this->themeRepository->add($theme, $actor->getUserId(), DateTime::now());
        });
        if (!$result instanceof ThemeRecord) {
            throw new ThemeInvalidException('Theme transaction result is invalid');
        }

        return $result;
    }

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
    public function update(RequestActor $actor, int $themeId, ThemePatch $patch): ThemeRecord
    {
        $record = $this->themeRepository->getOwned($themeId, $actor->getUserId());
        if ($patch->isEmpty()) {
            throw new ThemeInvalidException('Theme patch is empty');
        }

        return $this->themeRepository->update($record, $patch, DateTime::now());
    }

    /**
     * Удаляет свою тему и чистит её ссылки одной транзакцией.
     *
     * @param RequestActor $actor Актор.
     * @param int $themeId Тема.
     *
     * @return void
     *
     * @throws ThemeNotFoundException Если темы нет или она чужая.
     */
    public function delete(RequestActor $actor, int $themeId): void
    {
        $record = $this->themeRepository->getOwned($themeId, $actor->getUserId());
        $this->gateway->transaction(function () use ($actor, $record): void {
            $now = DateTime::now();
            $this->pageRepository->deleteByThemeRef($actor->getUserId(), $record->getRef());
            $this->preferenceRepository->clearRef($actor->getUserId(), $record->getRef(), $now);
            $this->themeRepository->delete($record->getId());
        });
    }

    /**
     * Пишет тему по умолчанию.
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
    public function setDefault(RequestActor $actor, ?string $themeRef): void
    {
        $resolvedRef = $this->resolveAssignableRef($actor, $themeRef);
        $this->preferenceRepository->save($actor->getUserId(), $resolvedRef, DateTime::now());
    }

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
    public function setPageTheme(RequestActor $actor, string $pageKey, string $themeRef): void
    {
        $normalizedPageKey = ThemePageKey::fromString($pageKey)->toString();
        $resolvedRef = $this->resolveAssignableRef($actor, $themeRef);
        if ($resolvedRef === null) {
            throw new ThemeInvalidException('Theme page ref is required');
        }

        $this->pageRepository->set($actor->getUserId(), $normalizedPageKey, $resolvedRef, DateTime::now());
    }

    /**
     * Снимает тему страницы.
     *
     * @param RequestActor $actor Актор.
     * @param string $pageKey Ключ страницы.
     *
     * @return void
     *
     * @throws ThemeInvalidException Если ключ страницы недопустим.
     */
    public function clearPageTheme(RequestActor $actor, string $pageKey): void
    {
        $normalizedPageKey = ThemePageKey::fromString($pageKey)->toString();
        $this->pageRepository->deleteByPage($actor->getUserId(), $normalizedPageKey);
    }

    /**
     * Проверяет ссылку на запись и существование темы.
     *
     * @param RequestActor $actor Актор.
     * @param string|null $themeRef Ссылка или null.
     *
     * @return string|null Каноническая ссылка или null.
     *
     * @throws ThemeInvalidException Если формат битый или встроенная тема неизвестна.
     * @throws ThemeNotFoundException Если пользовательской темы нет или она чужая.
     */
    private function resolveAssignableRef(RequestActor $actor, ?string $themeRef): ?string
    {
        if ($themeRef === null) {
            return null;
        }

        $ref = ThemeRef::fromString($themeRef);
        if ($ref->isUser()) {
            $userId = $ref->getUserId();
            if ($userId === null) {
                throw new ThemeInvalidException('Theme user ref is invalid');
            }

            return $this->themeRepository->getOwned($userId, $actor->getUserId())->getRef();
        }

        if (!BuiltinThemeRefs::contains($ref->toString())) {
            throw new ThemeInvalidException('Theme built-in ref is unknown');
        }

        return $ref->toString();
    }
}
