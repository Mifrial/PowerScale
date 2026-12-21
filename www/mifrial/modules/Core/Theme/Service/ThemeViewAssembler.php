<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Service;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Dto\ThemeState;

/**
 * JSON-вид темы и состояния тем.
 */
final class ThemeViewAssembler
{
    /**
     * Одна тема.
     *
     * @param ThemeRecord $record Запись.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(ThemeRecord $record): array
    {
        return [
            'id' => $record->getId(),
            'ref' => $record->getRef(),
            'title' => $record->getTitle(),
            'seeds' => $record->getSeeds()->toArray(),
            'createdAt' => $record->getCreatedAt()->toUnix(),
            'updatedAt' => $record->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Состояние тем: карта страниц всегда JSON-объект.
     *
     * @param ThemeState $state Снимок.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleState(ThemeState $state): array
    {
        $pageThemes = [];
        foreach ($state->getPageThemes() as $pageTheme) {
            $pageThemes[$pageTheme->getPageKey()] = $pageTheme->getThemeRef();
        }

        return [
            'themes' => array_map(
                fn (ThemeRecord $record): array => $this->assemble($record),
                $state->getThemes(),
            ),
            'defaultThemeRef' => $state->getDefaultThemeRef(),
            'pageThemes' => new JsonObject($pageThemes),
        ];
    }
}
