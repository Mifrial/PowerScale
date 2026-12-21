<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto;

use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemeSeeds;
use Mifrial\Core\Theme\Value\ThemeTitle;

/**
 * Поля новой темы.
 */
final class NewTheme
{
    /**
     * Создаёт DTO из проверенных значений.
     *
     * @param ThemeTitle $title Название.
     * @param ThemeSeeds $seeds Seed-данные.
     *
     * @return void
     */
    private function __construct(
        private readonly ThemeTitle $title,
        private readonly ThemeSeeds $seeds,
    ) {
    }

    /**
     * Проверяет и собирает новую тему.
     *
     * @param mixed $values Поля запроса.
     *
     * @return self Тема.
     *
     * @throws ThemeInvalidException Если форма полей недопустима.
     */
    public static function fromNormalized(mixed $values): self
    {
        if (!is_array($values)) {
            throw new ThemeInvalidException('Theme values must be an object');
        }

        $title = $values['title'] ?? null;
        $seeds = $values['seeds'] ?? null;
        if (!is_string($title) || !is_array($seeds)) {
            throw new ThemeInvalidException('Theme title and seeds are required');
        }

        return new self(
            ThemeTitle::fromString($title),
            ThemeSeeds::fromNormalized($seeds),
        );
    }

    /**
     * Название.
     *
     * @return ThemeTitle Название.
     */
    public function getTitle(): ThemeTitle
    {
        return $this->title;
    }

    /**
     * Seed-данные.
     *
     * @return ThemeSeeds Seed-данные.
     */
    public function getSeeds(): ThemeSeeds
    {
        return $this->seeds;
    }
}
