<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Геттеры строки фигуры, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBody;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка `game_piece`.
 */
final class GamePieceRecord
{
    private const INVALID = 'Game piece row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $sceneId Сцена.
     * @param string $pieceKind Вид фигуры.
     * @param string|null $actorKind Вид субъекта.
     * @param int|null $actorId Строка персонажа или NPC.
     * @param int|null $objectTemplateId Шаблон объекта.
     * @param int|null $objectTemplateVersion Версия шаблона.
     * @param array<string, mixed>|null $objectProps Снимок объекта.
     * @param string $label Подпись.
     * @param int|null $boardId Поле.
     * @param int|null $x Координата.
     * @param int|null $y Координата.
     * @param int $facing Поворот.
     * @param int $radius Радиус.
     * @param int|null $height Высота.
     * @param array<string, mixed>|null $base База в единицах сцены.
     * @param int|null $tint Оттенок.
     * @param bool $isPlaced Размещена ли.
     * @param bool $isHidden Скрыта ли.
     * @param string $controlMode Режим управления.
     * @param array<int, int> $controlUserIds Пользователи объекта.
     * @param array<string, mixed>|null $pieceState Состояние.
     * @param int $version Версия для CAS.
     * @param DateTime $createdAt Создана.
     * @param DateTime $updatedAt Обновлена.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $sceneId,
        private readonly string $pieceKind,
        private readonly ?string $actorKind,
        private readonly ?int $actorId,
        private readonly ?int $objectTemplateId,
        private readonly ?int $objectTemplateVersion,
        private readonly ?array $objectProps,
        private readonly string $label,
        private readonly ?int $boardId,
        private readonly ?int $x,
        private readonly ?int $y,
        private readonly int $surfaceLevel,
        private readonly int $facing,
        private readonly int $radius,
        private readonly ?int $height,
        private readonly ?array $base,
        private readonly ?int $tint,
        private readonly bool $isPlaced,
        private readonly bool $isHidden,
        private readonly string $controlMode,
        private readonly array $controlUserIds,
        private readonly ?array $pieceState,
        private readonly int $version,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Запись.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'scene_id', self::INVALID),
            GameRowFields::string($fields, 'piece_kind', self::INVALID),
            GameRowFields::nullableString($fields, 'actor_kind', self::INVALID),
            GameRowFields::nullableInt($fields, 'actor_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'object_template_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'object_template_version', self::INVALID),
            GameRowFields::optionalArray($fields, 'object_props', self::INVALID),
            GameRowFields::string($fields, 'label', self::INVALID),
            GameRowFields::nullableInt($fields, 'board_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'x', self::INVALID),
            GameRowFields::nullableInt($fields, 'y', self::INVALID),
            GameRowFields::int($fields, 'surface_level', self::INVALID),
            GameRowFields::int($fields, 'facing', self::INVALID),
            GameRowFields::int($fields, 'radius', self::INVALID),
            GameRowFields::nullableInt($fields, 'height', self::INVALID),
            GameRowFields::optionalArray($fields, 'base', self::INVALID),
            GameRowFields::nullableInt($fields, 'tint', self::INVALID),
            GameRowFields::bool($fields, 'is_placed', self::INVALID),
            GameRowFields::bool($fields, 'is_hidden', self::INVALID),
            GameRowFields::string($fields, 'control_mode', self::INVALID),
            self::intList($fields, 'control_user_ids'),
            GameRowFields::optionalArray($fields, 'piece_state', self::INVALID),
            GameRowFields::int($fields, 'version', self::INVALID),
            GameRowFields::dateTime($fields, 'created_at', self::INVALID),
            GameRowFields::dateTime($fields, 'updated_at', self::INVALID),
        );
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Сцена.
     *
     * @return int Id сцены.
     */
    public function getSceneId(): int
    {
        return $this->sceneId;
    }

    /**
     * Вид фигуры.
     *
     * @return string Код вида.
     */
    public function getPieceKind(): string
    {
        return $this->pieceKind;
    }

    /**
     * Вид субъекта.
     *
     * @return string|null Код или null.
     */
    public function getActorKind(): ?string
    {
        return $this->actorKind;
    }

    /**
     * Строка персонажа или NPC.
     *
     * @return int|null Id или null.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /**
     * Шаблон объекта.
     *
     * @return int|null Id или null.
     */
    public function getObjectTemplateId(): ?int
    {
        return $this->objectTemplateId;
    }

    /**
     * Версия шаблона.
     *
     * @return int|null Версия или null.
     */
    public function getObjectTemplateVersion(): ?int
    {
        return $this->objectTemplateVersion;
    }

    /**
     * Снимок объекта.
     *
     * @return array<string, mixed>|null Свойства или null.
     */
    public function getObjectProps(): ?array
    {
        return $this->objectProps;
    }

    /**
     * Подпись.
     *
     * @return string Подпись.
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Поле.
     *
     * @return int|null Id или null.
     */
    public function getBoardId(): ?int
    {
        return $this->boardId;
    }

    /**
     * Координата X.
     *
     * @return int|null Значение или null.
     */
    public function getX(): ?int
    {
        return $this->x;
    }

    /**
     * Координата Y.
     *
     * @return int|null Значение или null.
     */
    public function getY(): ?int
    {
        return $this->y;
    }

    /**
     * Уровень поверхности: 0 — пол поля, больше — настилы и проходимая крыша.
     *
     * @return int Уровень.
     */
    public function getSurfaceLevel(): int
    {
        return $this->surfaceLevel;
    }

    /**
     * Поворот.
     *
     * @return int Градусы.
     */
    public function getFacing(): int
    {
        return $this->facing;
    }

    /**
     * Радиус.
     *
     * @return int Радиус.
     */
    public function getRadius(): int
    {
        return $this->radius;
    }

    /**
     * Габарит движения: база на один размер меньше.
     *
     * @return int Радиус в единицах сцены.
     */
    public function getClearanceRadius(): int
    {
        return CharacterBody::clearanceRadius($this->radius);
    }

    /**
     * Высота.
     *
     * @return int|null Значение или null.
     */
    public function getHeight(): ?int
    {
        return $this->height;
    }

    /**
     * База фигуры в единицах сцены.
     *
     * @return array<string, mixed>|null База или null.
     */
    public function getBase(): ?array
    {
        return $this->base;
    }

    /**
     * Оттенок.
     *
     * @return int|null Значение или null.
     */
    public function getTint(): ?int
    {
        return $this->tint;
    }

    /**
     * Размещена ли фигура.
     *
     * @return bool Флаг.
     */
    public function isPlaced(): bool
    {
        return $this->isPlaced;
    }

    /**
     * Скрыта ли фигура.
     *
     * @return bool Флаг.
     */
    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    /**
     * Режим управления.
     *
     * @return string Код режима.
     */
    public function getControlMode(): string
    {
        return $this->controlMode;
    }

    /**
     * Пользователи объекта.
     *
     * @return array<int, int> Id.
     */
    public function getControlUserIds(): array
    {
        return $this->controlUserIds;
    }

    /**
     * Состояние фигуры.
     *
     * @return array<string, mixed>|null Состояние или null.
     */
    public function getPieceState(): ?array
    {
        return $this->pieceState;
    }

    /**
     * Версия для CAS.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Создана.
     *
     * @return DateTime Дата.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Обновлена.
     *
     * @return DateTime Дата.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    /**
     * Список целых из JSON.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     *
     * @return array<int, int> Id.
     *
     * @throws GameInvalidException Если значение не список целых.
     */
    private static function intList(array $fields, string $key): array
    {
        $values = GameRowFields::array($fields, $key, self::INVALID);
        $ids = [];
        foreach ($values as $value) {
            if (!is_int($value)) {
                throw new GameInvalidException(self::INVALID);
            }

            $ids[] = $value;
        }

        return $ids;
    }
}
