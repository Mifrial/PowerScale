<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto;

use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemeSeeds;
use Mifrial\Core\Theme\Value\ThemeTitle;

/**
 * Частичное обновление темы: null — «не менять».
 */
final class ThemePatch
{
    /**
     * Создаёт DTO из проверенных значений.
     *
     * @param ThemeTitle|null $title Новое название.
     * @param ThemeSeeds|null $seeds Новые seed-данные.
     *
     * @return void
     */
    private function __construct(
        private readonly ?ThemeTitle $title,
        private readonly ?ThemeSeeds $seeds,
    ) {
    }

    /**
     * Проверяет и собирает patch.
     *
     * @param mixed $values Поля запроса.
     *
     * @return self Patch.
     *
     * @throws ThemeInvalidException Если форма полей недопустима.
     */
    public static function fromNormalized(mixed $values): self
    {
        if (!is_array($values)) {
            throw new ThemeInvalidException('Theme patch must be an object');
        }

        $title = $values['title'] ?? null;
        if ($title !== null && !is_string($title)) {
            throw new ThemeInvalidException('Theme title is invalid');
        }

        $seeds = $values['seeds'] ?? null;
        if ($seeds !== null && !is_array($seeds)) {
            throw new ThemeInvalidException('Theme seeds are invalid');
        }

        return new self(
            $title === null ? null : ThemeTitle::fromString($title),
            $seeds === null ? null : ThemeSeeds::fromNormalized($seeds),
        );
    }

    /**
     * Новое название или null.
     *
     * @return ThemeTitle|null Название.
     */
    public function getTitle(): ?ThemeTitle
    {
        return $this->title;
    }

    /**
     * Новые seed-данные или null.
     *
     * @return ThemeSeeds|null Seed-данные.
     */
    public function getSeeds(): ?ThemeSeeds
    {
        return $this->seeds;
    }

    /**
     * Есть ли что менять.
     *
     * @return bool true, если оба поля null.
     */
    public function isEmpty(): bool
    {
        return $this->title === null && $this->seeds === null;
    }
}
