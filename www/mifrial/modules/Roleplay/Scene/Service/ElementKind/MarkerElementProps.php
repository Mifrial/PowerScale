<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Свойства маркера локации: роль и подпись.
 */
final class MarkerElementProps extends AbstractElementProps
{
    private const MARKER_ROLES = ['player_start', 'npc_spawn', 'entrance', 'exit', 'loot', 'cover'];

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства маркера.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если роль неизвестна.
     */
    public function normalize(array $props, string $path, array $shape): array
    {
        $role = $this->stringOrDefault($props, 'role', $path . '.role', 'entrance');
        if (!in_array($role, self::MARKER_ROLES, true)) {
            throw new SceneInvalidException($path . '.role is unknown');
        }

        return [
            'props' => [
                'role' => $role,
                'label' => $this->label($props, $path . '.label'),
            ],
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
}
