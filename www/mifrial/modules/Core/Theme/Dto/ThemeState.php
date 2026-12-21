<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto;

/**
 * Состояние тем аккаунта: свои темы, default и назначения страниц.
 */
final class ThemeState
{
    /**
     * Создаёт снимок состояния.
     *
     * @param array<int, ThemeRecord> $themes Свои темы по id ASC.
     * @param string|null $defaultThemeRef Тема по умолчанию.
     * @param array<int, ThemePageRecord> $pageThemes Назначения страниц по page_key ASC.
     *
     * @return void
     */
    public function __construct(
        private readonly array $themes,
        private readonly ?string $defaultThemeRef,
        private readonly array $pageThemes,
    ) {
    }

    /**
     * Свои темы аккаунта.
     *
     * @return array<int, ThemeRecord> Темы.
     */
    public function getThemes(): array
    {
        return $this->themes;
    }

    /**
     * Тема по умолчанию или null.
     *
     * @return string|null Ссылка.
     */
    public function getDefaultThemeRef(): ?string
    {
        return $this->defaultThemeRef;
    }

    /**
     * Назначения страниц.
     *
     * @return array<int, ThemePageRecord> Назначения.
     */
    public function getPageThemes(): array
    {
        return $this->pageThemes;
    }
}
