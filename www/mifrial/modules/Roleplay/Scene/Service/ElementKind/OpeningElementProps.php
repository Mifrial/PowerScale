<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Свойства проёма: вид, состояние, обзор, подоконник и перемычка.
 */
final class OpeningElementProps extends AbstractElementProps
{
    private const OPENING_KINDS = ['door', 'window', 'gate', 'stairs', 'teleport'];

    private const OPENING_STATES = ['open', 'closed'];

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства проёма.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    public function normalize(array $props, string $path, array $shape): array
    {
        $openingKind = $this->openingKind($props, $path);
        $state = $this->openingState($props, $path);
        $normalized = $this->openingProps($props, $path, $openingKind, $state);

        // Метки технического перехода лестницы живут в props проёма: без них
        // после записи генератор не найдёт свои площадки и создаст дубликаты.
        if ($openingKind === 'stairs') {
            $normalized = array_merge($normalized, $this->stairsTransitionProps($props, $path));
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter

    /**
     * Вид проёма.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Вид.
     *
     * @throws SceneInvalidException Если вид неизвестен.
     */
    private function openingKind(array $props, string $path): string
    {
        $openingKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'door');
        if (!in_array($openingKind, self::OPENING_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        return $openingKind;
    }

    /**
     * Состояние проёма.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Состояние.
     *
     * @throws SceneInvalidException Если состояние неизвестно.
     */
    private function openingState(array $props, string $path): string
    {
        $state = $this->stringOrDefault($props, 'state', $path . '.state', 'closed');
        if (!in_array($state, self::OPENING_STATES, true)) {
            throw new SceneInvalidException($path . '.state is invalid');
        }

        return $state;
    }

    /**
     * Основные свойства проёма.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $openingKind Вид проёма.
     * @param string $state Состояние.
     *
     * @return array<string, mixed> Свойства.
     */
    private function openingProps(array $props, string $path, string $openingKind, string $state): array
    {
        // Дверь закрыта — глухая стена, окно — видно выше подоконника.
        $blocksVisionDefault = $openingKind !== 'window';

        return [
            'kind' => $openingKind,
            'state' => $state,
            'blocksVision' => $this->boolOrDefault(
                $props,
                'blocksVision',
                $path . '.blocksVision',
                $blocksVisionDefault,
            ),
            'sill' => $this->fields->intOrDefault($props, 'sill', $path . '.sill', 0, 0, 100000),
            'lintel' => $this->fields->intOrDefault($props, 'lintel', $path . '.lintel', 0, 0, 100000),
        ];
    }

    /**
     * Метки технического перехода лестницы: id марша и роль элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Метки.
     *
     * @throws SceneInvalidException Если роль неизвестна.
     */
    private function stairsTransitionProps(array $props, string $path): array
    {
        $generatedByStairs = $this->fields->optionalIdentifier(
            $props,
            'generatedByStairs',
            $path . '.generatedByStairs',
        );
        $role = $this->stringOrDefault($props, 'stairsTransitionRole', $path . '.stairsTransitionRole', '');
        if ($role !== '' && !in_array($role, ['lower', 'upper', 'well'], true)) {
            throw new SceneInvalidException($path . '.stairsTransitionRole is invalid');
        }

        $transition = [];
        if ($generatedByStairs !== null) {
            $transition['generatedByStairs'] = $generatedByStairs;
        }

        if ($role !== '') {
            $transition['stairsTransitionRole'] = $role;
        }

        return $transition;
    }
}
