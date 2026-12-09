<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use JsonException;
use Mifrial\Core\Cache\Exception\CacheException;
use Mifrial\Core\Cache\Interface\Service\ICacheStore;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;

/**
 * Полный пересчёт листа с content-addressed кэшем.
 *
 * Ключ — хэш входа (срез ревизии, choices, sheet и runtime-состояния), поэтому
 * устаревание невозможно: изменился вход — изменился ключ. Значение — только
 * массивы, поэтому payload хранится как JSON. Ошибки кэша не ломают расчёт:
 * промах или битый payload просто уходят в источник.
 */
final class CharacterSheetCache implements ICharacterSheets
{
    private const KEY_PREFIX = 'cs:sheet:';

    private const TTL_SECONDS = 3600;

    /**
     * Создаёт кэширующий валидатор.
     *
     * @param ICharacterSheets $source Источник расчёта.
     * @param ICacheStore $cacheStore Хранилище.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterSheets $source,
        private readonly ICacheStore $cacheStore,
    ) {
    }

    /**
     * Строит снимок и problems. Запись персонажа не делает.
     *
     * @param CharacterRuleSlice $slice Уже загруженный срез.
     * @param CharacterChoices $choices Выборы.
     * @param bool $requireRecorded Требовать непустые хранилища.
     *
     * @return CharacterValidation Снимок и отказы.
     */
    public function validate(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        bool $requireRecorded = true,
    ): CharacterValidation {
        return $this->source->validate($slice, $choices, $requireRecorded);
    }

    /**
     * Полный пересчёт производных ключей sheet.
     *
     * @param CharacterRuleSlice $slice Уже загруженный срез.
     * @param array<string, mixed> $choices Документ choices.
     * @param array<string, mixed> $sheet Документ sheet.
     * @param array<int, array<string, mixed>> $runtimeSenses Временные чувства из игры.
     * @param array<int, array<string, mixed>> $runtimeStates Временные состояния цели из игры.
     *
     * @return array<string, mixed> Sheet после compute.
     */
    public function compute(
        CharacterRuleSlice $slice,
        array $choices,
        array $sheet,
        array $runtimeSenses = [],
        array $runtimeStates = [],
    ): array {
        if (!$this->cacheStore->isUsable()) {
            return $this->source->compute($slice, $choices, $sheet, $runtimeSenses, $runtimeStates);
        }

        $key = $this->key($slice, $choices, $sheet, $runtimeSenses, $runtimeStates);
        $cached = $this->read($key);
        if ($cached !== null) {
            return $cached;
        }

        $computed = $this->source->compute($slice, $choices, $sheet, $runtimeSenses, $runtimeStates);
        $this->write($key, $computed);

        return $computed;
    }

    /**
     * Пустой validate сохранённого документа choices. Запись не делает.
     *
     * @param int $spaceId Мир листа.
     * @param int $rulesRevision Ревизия листа.
     * @param array<string, mixed> $choices Документ choices.
     *
     * @return bool true, если отказов нет.
     */
    public function acceptsStoredChoices(int $spaceId, int $rulesRevision, array $choices): bool
    {
        return $this->source->acceptsStoredChoices($spaceId, $rulesRevision, $choices);
    }

    /**
     * Ключ content-addressed кэша.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $choices Выборы.
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, array<string, mixed>> $runtimeSenses Чувства.
     * @param array<int, array<string, mixed>> $runtimeStates Состояния.
     *
     * @return string Ключ.
     */
    private function key(
        CharacterRuleSlice $slice,
        array $choices,
        array $sheet,
        array $runtimeSenses,
        array $runtimeStates,
    ): string {
        $versionIds = [];
        foreach ($slice->getLiveRules() as $rule) {
            $versionIds[] = $rule->getVersionId();
        }

        $hash = hash('xxh128', serialize([
            CharacterComputeVersion::VERSION,
            $slice->getSpaceId(),
            $slice->getSpaceCode(),
            $slice->getRevision(),
            $versionIds,
            $choices,
            $sheet,
            $runtimeSenses,
            $runtimeStates,
        ]));

        return self::KEY_PREFIX . $hash;
    }

    /**
     * Читает массив или отдаёт промах.
     *
     * @param string $key Ключ.
     *
     * @return array<string, mixed>|null Лист или null.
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
     * Пишет лист; ошибка кэша не выходит наружу.
     *
     * @param string $key Ключ.
     * @param array<string, mixed> $computed Лист.
     *
     * @return void
     */
    private function write(string $key, array $computed): void
    {
        try {
            $payload = json_encode($computed, JSON_THROW_ON_ERROR);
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
