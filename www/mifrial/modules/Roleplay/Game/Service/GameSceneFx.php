<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SceneVfxCue;

/**
 * Заказ сцены на визуальный эффект: общий вид для ответа каста и вложения чата.
 *
 * Сервер не знает координат фигур: он передаёт только форму — какой эффект,
 * к какой цели и по какому событию. Одна сборка на оба канала не даёт ответу и
 * чату разойтись в форме.
 */
final class GameSceneFx
{
    /**
     * Заказ на сотворение: эффекты каста по его целям.
     *
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     * @param string $castKey Ключ каста.
     *
     * @return array<string, mixed>|null Заказ или null, если карточка молчит.
     */
    public static function castPayload(GameSpellCastPrepared $prepared, string $castKey): ?array
    {
        $targets = $prepared->targets;
        if ($targets === []) {
            $single = $prepared->damageTarget ?? $prepared->target;
            $targets = $single === null ? [] : [$single];
        }

        return self::payload(
            'cast',
            $prepared->spell->getBase()->getVfx(),
            $prepared->casterKind . ':' . $prepared->casterId,
            $castKey,
            array_map(
                static fn (array $target): string => $target['type'] . ':' . $target['id'],
                $targets,
            ),
            null,
            null,
            self::areaOf($prepared),
        );
    }

    /**
     * Заказ на попадание заклинания: эффекты карточки с `on: hit`.
     *
     * Касание объявляется до броска атаки, поэтому эффект попадания нельзя
     * вешать на объявление: при промахе молния ударила бы по цели зря.
     *
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     * @param string $castKey Ключ попадания.
     * @param string $targetKey Кого поразили.
     *
     * @return array<string, mixed>|null Заказ или null, если карточка молчит.
     */
    public static function hitPayload(GameSpellCastPrepared $prepared, string $castKey, string $targetKey): ?array
    {
        return self::hitPayloadOf(
            $prepared->spell->getBase()->getVfx(),
            $prepared->casterKind . ':' . $prepared->casterId,
            $castKey,
            $targetKey,
        );
    }

    /**
     * Заказ на попадание из готового списка эффектов карточки.
     *
     * @param array<int, SceneVfxCue> $cues Эффекты карточки.
     * @param string $casterKey Кто сотворил.
     * @param string $castKey Ключ попадания.
     * @param string $targetKey Кого поразили.
     *
     * @return array<string, mixed>|null Заказ или null, если эффектов `hit` нет.
     */
    public static function hitPayloadOf(
        array $cues,
        string $casterKey,
        string $castKey,
        string $targetKey,
    ): ?array {
        $hitCues = array_values(array_filter(
            $cues,
            static fn (SceneVfxCue $cue): bool => $cue->getOn() === 'hit',
        ));

        return self::payload('hit', $hitCues, $casterKey, $castKey, [$targetKey]);
    }

    /**
     * Заказ на взрыв магического отклонения.
     *
     * @param array<int, SceneVfxCue> $cues Эффекты взрыва из карточки отклонения.
     * @param string $casterKey Кто сотворил.
     * @param string $castKey Ключ каста.
     * @param int|null $radius Радиус взрыва в единицах сцены или null.
     * @param list<string> $targetKeys Кто попал в радиус.
     *
     * @return array<string, mixed>|null Заказ или null, если карточка молчит.
     */
    public static function burstPayload(
        array $cues,
        string $casterKey,
        string $castKey,
        ?int $radius,
        array $targetKeys,
    ): ?array {
        $burstCues = array_values(array_filter(
            $cues,
            static fn (SceneVfxCue $cue): bool => $cue->getOn() === 'burst',
        ));

        return self::payload('burst', $burstCues, $casterKey, $castKey . ':burst', $targetKeys, null, $radius);
    }

    /**
     * Заказ на прыжок цепи: дуга от предыдущей цели к новой.
     *
     * @param array<string, mixed> $chain Состояние цепи.
     * @param string $targetKey Новая цель.
     * @param string $fromKey Предыдущая цель.
     * @param string $castKey Ключ прыжка.
     *
     * @return array<string, mixed>|null Заказ или null, если карточка молчит.
     */
    public static function hopPayload(array $chain, string $targetKey, string $fromKey, string $castKey): ?array
    {
        $cues = is_array($chain['vfx'] ?? null) ? $chain['vfx'] : [];
        $casterKey = is_string($chain['casterKey'] ?? null) ? $chain['casterKey'] : '';
        if ($casterKey === '') {
            return null;
        }

        return self::payload('hit', $cues, $casterKey, $castKey, [$targetKey], $fromKey);
    }

    /**
     * Собирает заказ из эффектов правила.
     *
     * @param string $trigger Событие: cast или hit.
     * @param array<int, SceneVfxCue|array<string, mixed>> $cues Эффекты правила.
     * @param string $casterKey Кто сотворил.
     * @param string $castKey Ключ каста или прыжка.
     * @param list<string> $targetKeys Цели в порядке разрешения.
     * @param string|null $fromKey Предыдущая цель цепи.
     * @param int|null $radius Радиус взрыва в единицах сцены.
     * @param array{size: array{base: int, size: int}, direction?: int}|null $area Геометрия площади.
     *
     * @return array<string, mixed>|null Заказ или null, если играть нечего.
     */
    private static function payload(
        string $trigger,
        array $cues,
        string $casterKey,
        string $castKey,
        array $targetKeys,
        ?string $fromKey = null,
        ?int $radius = null,
        ?array $area = null,
    ): ?array {
        $rows = self::encode($cues);
        if ($rows === []) {
            return null;
        }

        $payload = [
            'trigger' => $trigger,
            'cues' => $rows,
            'casterKey' => $casterKey,
            'castKey' => $castKey,
            'targetKeys' => $targetKeys,
        ];
        if ($fromKey !== null && $fromKey !== '') {
            $payload['fromKey'] = $fromKey;
        }

        if ($radius !== null && $radius > 0) {
            $payload['radius'] = $radius;
        }

        if ($area !== null) {
            $payload['area'] = $area;
        }

        return $payload;
    }

    /**
     * Геометрия площади каста: размер в ипари и ось, если игрок её задал.
     *
     * Сцена растянет конусный эффект на эту длину и повернёт по оси; без оси
     * клиент возьмёт взгляд кастера. Взрыву и одиночной цели поля не нужны.
     *
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     *
     * @return array{size: array{base: int, size: int}, direction?: int}|null Поля или null.
     */
    private static function areaOf(GameSpellCastPrepared $prepared): ?array
    {
        if ($prepared->spell->getSpell()->getTargeting() !== 'area') {
            return null;
        }

        $size = (new GameSpellAreaSize())->resolve($prepared);
        if ($size === null) {
            return null;
        }

        $area = [
            'size' => [
                'base' => $size->getBase(),
                'size' => $size->getSize(),
            ],
        ];
        if ($prepared->areaDirection !== null) {
            $area['direction'] = $prepared->areaDirection;
        }

        return $area;
    }

    /**
     * Приводит эффекты к форме ответа.
     *
     * @param array<int, SceneVfxCue|array<string, mixed>> $cues Эффекты правила.
     *
     * @return list<array<string, mixed>> Строки эффектов.
     */
    private static function encode(array $cues): array
    {
        $rows = [];
        foreach ($cues as $cue) {
            if ($cue instanceof SceneVfxCue) {
                $rows[] = $cue->toArray();

                continue;
            }

            if (self::isCueRow($cue)) {
                $rows[] = $cue;
            }
        }

        return $rows;
    }

    /**
     * Строка эффекта из состояния цепи: чужая форма — пропуск.
     *
     * @param array<string, mixed> $cue Строка.
     *
     * @return bool true, если строка пригодна для сцены.
     */
    private static function isCueRow(array $cue): bool
    {
        return is_string($cue['effectId'] ?? null)
            && $cue['effectId'] !== ''
            && in_array($cue['on'] ?? null, ['cast', 'hit', 'burst'], true)
            && in_array($cue['anchor'] ?? null, ['target', 'targets', 'caster', 'area'], true);
    }
}
