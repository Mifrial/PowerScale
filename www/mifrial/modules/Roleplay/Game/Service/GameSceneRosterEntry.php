<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBody;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterHeight;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyBaseSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

/**
 * Разворачивает пару состава в фигуру сцены.
 *
 * Общая точка для ручного состава ведущего и синхронизации с боем: участник
 * боя хранит `Character` id, а фигура — `game_character.id`.
 */
final class GameSceneRosterEntry
{
    private readonly SceneUnits $units;

    private readonly CharacterBody $bodies;

    private readonly CharacterHeight $heights;

    /**
     * Создаёт разбор.
     *
     * @param GameCharacterRepository $characters Строки персонажей.
     * @param GameNpcRepository $npcs NPC игры.
     * @param ICharacters $actuals Листы персонажей.
     * @param ICharacterRuleSlices $ruleSlices Срезы правил.
     *
     * @return void
     */
    public function __construct(
        private readonly GameCharacterRepository $characters,
        private readonly GameNpcRepository $npcs,
        private readonly ICharacters $actuals,
        private readonly ICharacterRuleSlices $ruleSlices,
    ) {
        $this->units = new SceneUnits();
        $this->bodies = new CharacterBody();
        $this->heights = new CharacterHeight();
    }

    /**
     * Поля фигуры по паре состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param mixed $entry Пара `kind`/`id`.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int} Запись.
     *
     * @throws GameInvalidException Если пара недопустима.
     */
    public function resolve(GameSceneRecord $scene, mixed $entry): array
    {
        $kind = is_array($entry) ? ($entry['kind'] ?? null) : null;
        $id = is_array($entry) ? ($entry['id'] ?? null) : null;
        if (($kind !== 'character' && $kind !== 'npc') || !is_int($id) || $id < 1) {
            throw new GameInvalidException('Game scene roster entry is invalid');
        }

        return $kind === 'character'
            ? $this->character($scene, $id)
            : $this->npc($scene, $id);
    }

    /**
     * Id субъекта фигуры для пары боя.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param string $type Character или NPC.
     * @param int $id Id участника боя.
     *
     * @return int|null Id субъекта фигуры или null.
     */
    public function actorId(GameSceneRecord $scene, string $type, int $id): ?int
    {
        if ($type === 'npc') {
            return $id;
        }

        try {
            return $this->characters->getByPair($scene->getGameId(), $id)->getId();
        } catch (GameNotFoundException) {
            return null;
        }
    }

    /**
     * Поля строки `game_piece`.
     *
     * @param array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int} $entry Запись.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(array $entry): array
    {
        return [
            'piece_kind' => $entry['pieceKind'],
            'actor_kind' => $entry['actorKind'],
            'actor_id' => $entry['actorId'],
            'label' => $entry['label'],
            'height' => $entry['height'],
            'base' => $entry['base'],
            'radius' => $entry['radius'],
            'control_mode' => 'master',
            'control_user_ids' => [],
        ];
    }

    /**
     * Проверяет, что геометрия записи отличается от строки фигуры.
     *
     * @param array{height: int, base: array<string, mixed>, radius: int} $entry Геометрия.
     * @param array<string, mixed> $piece Поля строки.
     *
     * @return bool true, если нужно писать.
     */
    public function geometryChanged(array $entry, array $piece): bool
    {
        return ($piece['height'] ?? null) !== $entry['height']
            || ($piece['radius'] ?? null) !== $entry['radius']
            || !$this->sameDocument($piece['base'] ?? null, $entry['base']);
    }

    /**
     * Сравнивает JSON-документы без учёта порядка ключей.
     *
     * @param mixed $left Первый документ.
     * @param mixed $right Второй документ.
     *
     * @return bool true, если документы эквивалентны.
     */
    private function sameDocument(mixed $left, mixed $right): bool
    {
        return $this->canonical($left) === $this->canonical($right);
    }

    /**
     * Рекурсивно сортирует ключи документа.
     *
     * @param mixed $value Значение.
     *
     * @return mixed Значение с упорядоченными ключами.
     */
    private function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $ordered = [];
        foreach ($value as $key => $item) {
            $ordered[$key] = $this->canonical($item);
        }

        ksort($ordered);

        return $ordered;
    }

    /**
     * Фигура персонажа из состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $characterId Персонаж.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int} Запись.
     *
     * @throws GameInvalidException Если персонаж недопустим.
     */
    private function character(GameSceneRecord $scene, int $characterId): array
    {
        try {
            $record = $this->characters->getByPair($scene->getGameId(), $characterId);
        } catch (GameNotFoundException $exception) {
            throw new GameInvalidException('Game scene roster character is not in game', $exception);
        }

        if ($record->getStatus() !== 'active') {
            throw new GameInvalidException('Game scene roster character is not active');
        }

        $sheet = [];
        $choices = [];
        $slice = null;
        try {
            $actual = $this->actuals->get($record->getCharacterId());
            $sheet = $actual->getSheet();
            $choices = $actual->getChoices();
            $slice = $this->ruleSlices->get($actual->getSpaceId(), $actual->getRulesRevision());
        } catch (CharacterInvalidException | CharacterNotFoundException) {
            $slice = null;
        }

        $geometry = $this->geometry($scene, $sheet, $choices, $slice);

        return [
            'pieceKind' => 'character',
            'actorKind' => 'character',
            'actorId' => $record->getId(),
            'label' => '',
            'height' => $geometry['height'],
            'base' => $geometry['base'],
            'radius' => $geometry['radius'],
        ];
    }

    /**
     * Фигура NPC из состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $npcId NPC.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string, height: int, base: array<string, mixed>, radius: int} Запись.
     *
     * @throws GameInvalidException Если NPC чужой игры.
     */
    private function npc(GameSceneRecord $scene, int $npcId): array
    {
        try {
            $npc = $this->npcs->getById($npcId);
        } catch (GameNotFoundException $exception) {
            throw new GameInvalidException('Game scene roster NPC is not found', $exception);
        }

        if ($npc->getGameId() !== $scene->getGameId()) {
            throw new GameInvalidException('Game scene roster NPC belongs to another game');
        }

        $version = $npc->getVersion();
        $sheet = is_array($version['sheet'] ?? null) ? $version['sheet'] : [];
        $choices = is_array($version['choices'] ?? null) ? $version['choices'] : [];
        $slice = $this->npcSlice($version);
        $geometry = $this->geometry($scene, $sheet, $choices, $slice);

        return [
            'pieceKind' => 'npc',
            'actorKind' => 'npc',
            'actorId' => $npc->getId(),
            'label' => $npc->getName(),
            'height' => $geometry['height'],
            'base' => $geometry['base'],
            'radius' => $geometry['radius'],
        ];
    }

    /**
     * Срез правил версии NPC.
     *
     * @param array<string, mixed> $version Версия NPC.
     *
     * @return CharacterRuleSlice|null Срез или null.
     */
    private function npcSlice(array $version): ?CharacterRuleSlice
    {
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_int($spaceId) || !is_int($revision)) {
            return null;
        }

        try {
            return $this->ruleSlices->get($spaceId, $revision);
        } catch (CharacterInvalidException | CharacterNotFoundException) {
            return null;
        }
    }

    /**
     * Высота, база и производный радиус в единицах сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Выборы.
     * @param CharacterRuleSlice|null $slice Срез или null.
     *
     * @return array{height: int, base: array<string, mixed>, radius: int} Геометрия.
     */
    private function geometry(
        GameSceneRecord $scene,
        array $sheet,
        array $choices,
        ?CharacterRuleSlice $slice,
    ): array {
        $resolution = $scene->getResolution();
        $height = $this->heights->choice($sheet['height'] ?? null);
        $base = CharacterBody::fromSheet($sheet['body'] ?? null);
        $raceCode = is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : null;

        if (($height === null || $base === null) && $slice !== null) {
            $levels = is_array($sheet['abilityLevels'] ?? null) ? $sheet['abilityLevels'] : [];
            try {
                $resolved = $this->bodies->resolve($slice, $raceCode, $levels, $choices['height'] ?? null);
            } catch (RuleInvalidException) {
                $resolved = null;
            }

            if ($resolved !== null) {
                $height ??= $resolved['height'];
                $base ??= $resolved['base'];
            }
        }

        $base ??= BodyBaseSpec::humanoid();
        $baseUnits = $this->baseUnits($base, $resolution);

        return [
            'height' => $height === null ? $this->units->bodyHeight($resolution) : $this->units->fromIpari($height, $resolution),
            'base' => $baseUnits,
            'radius' => $this->radius($baseUnits),
        ];
    }

    /**
     * База в единицах сцены.
     *
     * @param BodyBaseSpec $base База в ипари.
     * @param int $resolution Разрешение локации.
     *
     * @return array<string, mixed> Документ базы.
     */
    private function baseUnits(BodyBaseSpec $base, int $resolution): array
    {
        $length = $base->getLength();

        return [
            'shape' => $base->getShape(),
            'width' => max(1, $this->units->fromIpari($base->getWidth(), $resolution)),
            'depth' => max(1, $this->units->fromIpari($base->getDepth(), $resolution)),
            'length' => $length === null ? null : max(1, $this->units->fromIpari($length, $resolution)),
            'orientation' => $base->getOrientation(),
            'angle' => $base->getAngle(),
        ];
    }

    /**
     * Производный описывающий радиус.
     *
     * @param array<string, mixed> $base База в единицах сцены.
     *
     * @return int Радиус.
     */
    private function radius(array $base): int
    {
        $width = is_int($base['width'] ?? null) ? $base['width'] : 1;
        $depth = is_int($base['depth'] ?? null) ? $base['depth'] : 1;
        $length = is_int($base['length'] ?? null) ? $base['length'] : null;
        $size = $length !== null && ($base['shape'] ?? null) === BodyBaseSpec::SHAPE_CAPSULE
            ? $length
            : max($width, $depth);

        return max(1, (int) ceil($size / 2));
    }
}
