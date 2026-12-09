<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use JsonException;
use Mifrial\Core\Cache\Exception\CacheException;
use Mifrial\Core\Cache\Interface\Service\ICacheStore;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;

/**
 * Content-addressed кэш полной сборки листа Character.
 *
 * Ключ включает ревизию, choices, expected/previous sheet и версию алгоритма,
 * поэтому изменившийся вход или код даёт другой ключ. Ошибки кэша fail-soft:
 * промах или битый payload уходят в источник.
 */
final class CharacterSheetEngineCache implements ICharacterSheetEngines
{
    private const KEY_PREFIX = 'cs:engine:';

    private const TTL_SECONDS = 3600;

    /**
     * Создаёт кэширующий движок.
     *
     * @param ICharacterSheetEngines $source Источник сборки.
     * @param ICacheStore $cacheStore Хранилище.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterSheetEngines $source,
        private readonly ICacheStore $cacheStore,
    ) {
    }

    /**
     * Собирает лист на ревизии.
     *
     * @param array<string, mixed> $choices Документ choices.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     * @param array<string, mixed>|null $expectedSheet Сверка или null.
     * @param array<string, mixed>|null $previousSheet Server-owned previous sheet.
     *
     * @return array<string, mixed> kind, problems, revision, choices, sheet, name.
     *
     * @throws ActionException INVALID_PARAMS.
     * @throws CharacterNotFoundException Если нет ревизии.
     */
    public function build(
        array $choices,
        int $spaceId,
        int $revision,
        ?array $expectedSheet,
        ?array $previousSheet = null,
    ): array {
        return $this->cached(
            'build',
            [
                'choices' => $choices,
                'spaceId' => $spaceId,
                'revision' => $revision,
                'expectedSheet' => $expectedSheet,
                'previousSheet' => $previousSheet,
            ],
            fn (): array => $this->source->build($choices, $spaceId, $revision, $expectedSheet, $previousSheet),
        );
    }

    /**
     * Ремапит choices по code и собирает лист целевой ревизии.
     *
     * @param array<string, mixed> $choices Документ choices.
     * @param int $spaceId Мир.
     * @param int $sourceRevision Исходная ревизия.
     * @param int $targetRevision Целевая ревизия.
     * @param array<string, mixed>|null $previousSheet Server-owned previous sheet.
     * @param int|null $sourceSpaceId Мир исходной ревизии.
     *
     * @return array<string, mixed> kind, problems, revision, choices, sheet, name.
     *
     * @throws ActionException INVALID_PARAMS.
     * @throws CharacterNotFoundException Если нет ревизии.
     */
    public function remap(
        array $choices,
        int $spaceId,
        int $sourceRevision,
        int $targetRevision,
        ?array $previousSheet = null,
        ?int $sourceSpaceId = null,
    ): array {
        return $this->cached(
            'remap',
            [
                'choices' => $choices,
                'spaceId' => $spaceId,
                'sourceRevision' => $sourceRevision,
                'targetRevision' => $targetRevision,
                'previousSheet' => $previousSheet,
                'sourceSpaceId' => $sourceSpaceId,
            ],
            fn (): array => $this->source->remap(
                $choices,
                $spaceId,
                $sourceRevision,
                $targetRevision,
                $previousSheet,
                $sourceSpaceId,
            ),
        );
    }

    /**
     * Возвращает значение из кэша или считает источник.
     *
     * @param string $operation Операция.
     * @param array<string, mixed> $input Вход.
     * @param callable(): array $compute Расчёт.
     *
     * @return array<string, mixed> Результат.
     */
    private function cached(string $operation, array $input, callable $compute): array
    {
        if (!$this->cacheStore->isUsable()) {
            return $compute();
        }

        $key = $this->key($operation, $input);
        $cached = $this->read($key);
        if ($cached !== null) {
            return $cached;
        }

        $computed = $compute();
        $this->write($key, $computed);

        return $computed;
    }

    /**
     * Ключ content-addressed кэша.
     *
     * @param string $operation Операция.
     * @param array<string, mixed> $input Вход.
     *
     * @return string Ключ.
     */
    private function key(string $operation, array $input): string
    {
        $hash = hash('xxh128', serialize([
            $operation,
            CharacterComputeVersion::VERSION,
            $input,
        ]));

        return self::KEY_PREFIX . $hash;
    }

    /**
     * Читает массив или отдаёт промах.
     *
     * @param string $key Ключ.
     *
     * @return array<string, mixed>|null Значение или null.
     */
    private function read(string $key): ?array
    {
        try {
            $payload = $this->cacheStore->read($key);
        } catch (CacheException) {
            return null;
        }

        if ($payload === null) {
            return null;
        }

        try {
            $value = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($value) ? $value : null;
    }

    /**
     * Пишет значение; ошибка кэша не выходит наружу.
     *
     * @param string $key Ключ.
     * @param array<string, mixed> $value Значение.
     *
     * @return void
     */
    private function write(string $key, array $value): void
    {
        try {
            $payload = json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        try {
            $this->cacheStore->write($key, $payload, self::TTL_SECONDS);
        } catch (CacheException) {
            return;
        }
    }
}
