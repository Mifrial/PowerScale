<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;

/**
 * Свойства проёма: вид, состояние, обзор, подоконник и перемычка.
 */
final class OpeningElementProps implements IElementPropsNormalizer
{
    private const OPENING_KINDS = ['door', 'window', 'gate', 'stairs', 'teleport'];

    private const OPENING_STATES = ['open', 'closed'];

    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     *
     * @return void
     */
    public function __construct(private readonly SceneSaveFields $fields)
    {
    }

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
        $openingKind = $this->fields->stringOrDefault($props, 'kind', $path . '.kind', 'door');
        if (!in_array($openingKind, self::OPENING_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $state = $this->fields->stringOrDefault($props, 'state', $path . '.state', 'closed');
        if (!in_array($state, self::OPENING_STATES, true)) {
            throw new SceneInvalidException($path . '.state is invalid');
        }

        // Дверь закрыта — глухая стена, окно — видно выше подоконника.
        $blocksVisionDefault = $openingKind !== 'window';

        $normalized = [
            'kind' => $openingKind,
            'state' => $state,
            'blocksVision' => $this->fields->boolOrDefault(
                $props,
                'blocksVision',
                $path . '.blocksVision',
                $blocksVisionDefault,
            ),
            'sill' => $this->fields->intOrDefault($props, 'sill', $path . '.sill', 0, 0, 100000),
            'lintel' => $this->fields->intOrDefault($props, 'lintel', $path . '.lintel', 0, 0, 100000),
        ];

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
        $role = $this->fields->stringOrDefault($props, 'stairsTransitionRole', $path . '.stairsTransitionRole', '');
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
