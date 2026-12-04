<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\ResourceSpend;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;

/**
 * Состояние одной пачки шагов движения.
 *
 * Живёт в пределах запроса и только на время `movementBatch`. Пока пачка
 * активна, проверки доступности и посчитанный лист переиспользуются, а
 * списания ОД копятся и пишутся одним заходом в конце.
 */
final class GameActionBatch
{
    private bool $active = false;

    private int $sheetVersion = 0;

    /**
     * @var list<ResourceSpend>
     */
    private array $spends = [];

    /**
     * @var array<string, AbilityWithBase>
     */
    private array $availability = [];

    /**
     * @var array<string, array{choices: array<string, mixed>, sheet: array<string, mixed>, owner: mixed}>
     */
    private array $documents = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $chat = [];

    /**
     * Открывает пачку.
     *
     * @param int $sheetVersion Версия листа на старте.
     *
     * @return void
     */
    public function begin(int $sheetVersion): void
    {
        $this->active = true;
        $this->sheetVersion = $sheetVersion;
        $this->spends = [];
        $this->availability = [];
        $this->documents = [];
        $this->chat = [];
    }

    /**
     * Закрывает пачку и сбрасывает состояние.
     *
     * @return void
     */
    public function end(): void
    {
        $this->active = false;
        $this->sheetVersion = 0;
        $this->spends = [];
        $this->availability = [];
        $this->documents = [];
        $this->chat = [];
    }

    /**
     * Идёт ли пачка.
     *
     * @return bool Флаг.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Версия листа на старте пачки.
     *
     * @return int Версия.
     */
    public function sheetVersion(): int
    {
        return $this->sheetVersion;
    }

    /**
     * Запоминает версию листа после промежуточной записи.
     *
     * @param int $version Версия.
     *
     * @return void
     */
    public function setSheetVersion(int $version): void
    {
        $this->sheetVersion = $version;
    }

    /**
     * Копит списания шага.
     *
     * @param list<ResourceSpend> $spends Траты.
     *
     * @return void
     */
    public function addSpends(array $spends): void
    {
        foreach ($spends as $spend) {
            $this->spends[] = $spend;
        }
    }

    /**
     * Накопленные траты.
     *
     * @return list<ResourceSpend> Траты.
     */
    public function spends(): array
    {
        return $this->spends;
    }

    /**
     * Сбрасывает накопленные траты после записи.
     *
     * @return void
     */
    public function clearSpends(): void
    {
        $this->spends = [];
    }

    /**
     * Вердикт доступности карточки.
     *
     * @param string $key Ключ.
     *
     * @return AbilityWithBase|null Спека или null.
     */
    public function availability(string $key): ?AbilityWithBase
    {
        return $this->availability[$key] ?? null;
    }

    /**
     * Запоминает вердикт доступности.
     *
     * @param string $key Ключ.
     * @param AbilityWithBase $spec Спека.
     *
     * @return void
     */
    public function rememberAvailability(string $key, AbilityWithBase $spec): void
    {
        $this->availability[$key] = $spec;
    }

    /**
     * Сбрасывает вердикты после изменения листа.
     *
     * @return void
     */
    public function resetAvailability(): void
    {
        $this->availability = [];
    }

    /**
     * Посчитанный документ актора.
     *
     * @param string $key Ключ.
     *
     * @return array{choices: array<string, mixed>, sheet: array<string, mixed>, owner: mixed}|null Документ.
     */
    public function document(string $key): ?array
    {
        return $this->documents[$key] ?? null;
    }

    /**
     * Запоминает документ актора.
     *
     * @param string $key Ключ.
     * @param array{choices: array<string, mixed>, sheet: array<string, mixed>, owner: mixed} $document Документ.
     *
     * @return void
     */
    public function rememberDocument(string $key, array $document): void
    {
        $this->documents[$key] = $document;
    }

    /**
     * Сбрасывает документы после изменения листа.
     *
     * @return void
     */
    public function resetDocuments(): void
    {
        $this->documents = [];
    }

    /**
     * Копит строку чата шага.
     *
     * @param array<string, mixed> $entry Строка.
     *
     * @return void
     */
    public function addChat(array $entry): void
    {
        $this->chat[] = $entry;
    }

    /**
     * Строки чата пачки.
     *
     * @return list<array<string, mixed>> Строки.
     */
    public function chat(): array
    {
        return $this->chat;
    }

    /**
     * Очищает строки чата после записи.
     *
     * @return void
     */
    public function clearChat(): void
    {
        $this->chat = [];
    }
}
