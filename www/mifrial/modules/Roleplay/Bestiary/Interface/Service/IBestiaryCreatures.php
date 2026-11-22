<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Interface\Service;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Низкоуровневый порт хранения существ без прав и HTTP.
 */
interface IBestiaryCreatures
{
    /**
     * Собирает лист и создаёт существо.
     *
     * @param BestiaryCreatureNew $new Поля новой записи.
     * @param array<mixed>|null $tags Сырые теги или null, если не заданы.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryInvalidException Если лист не собран или поля биты.
     */
    public function create(BestiaryCreatureNew $new, ?array $tags = null): BestiaryCreatureRecord;

    /**
     * Читает существо по id.
     *
     * @param int $creatureId Id.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function get(int $creatureId): BestiaryCreatureRecord;

    /**
     * Читает существо по id с проверкой прав по области.
     *
     * @param int $creatureId Id.
     * @param int $userId Актор.
     * @param int|null $gameId Игра контекста вызова или null.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryDeniedException Если чтение запрещено.
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getForActor(int $creatureId, int $userId, ?int $gameId = null): BestiaryCreatureRecord;

    /**
     * Пересобирает лист и пишет его с CAS.
     *
     * @param BestiaryCreatureRecord $record Текущая строка.
     * @param array<string, mixed> $choices Новые choices.
     * @param array<string, mixed>|null $meta Описание или null.
     * @param array<mixed>|null $tags Сырые теги или null, если теги не меняются.
     *
     * @return BestiaryCreatureRecord Строка после записи.
     *
     * @throws BestiaryConflictException Если CAS устарел.
     * @throws BestiaryInvalidException Если лист не собран или поля биты.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function save(
        BestiaryCreatureRecord $record,
        array $choices,
        ?array $meta = null,
        ?array $tags = null,
    ): BestiaryCreatureRecord;
}
