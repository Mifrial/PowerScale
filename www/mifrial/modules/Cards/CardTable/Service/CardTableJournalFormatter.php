<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Constant\CardTableChatType;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;

/**
 * Единственное место шаблонов текстов и вложений журнала карточного стола.
 */
final class CardTableJournalFormatter
{
    /**
     * Собирает текст и вложения сообщения по метаданным команды.
     *
     * @param CardTableCommandMeta $meta Метаданные команды.
     * @param CardTableRecord|null $table Стол на момент команды (для удалённого null).
     *
     * @return array{content: string, attachments: array<int, array<string, mixed>>} Сообщение.
     *
     * @throws CardInvalidException Если действие неизвестно.
     */
    public function format(CardTableCommandMeta $meta, ?CardTableRecord $table = null): array
    {
        return [
            'content' => $this->text($meta, $table),
            'attachments' => [
                [
                    'type' => CardTableChatType::TYPE,
                    'payload' => $this->payload($meta),
                ],
            ],
        ];
    }

    /**
     * Приватное вложение: только tableId и cardId публичной карты.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return array<string, int> Payload.
     */
    private function payload(CardTableCommandMeta $meta): array
    {
        $payload = ['tableId' => $meta->getTableId()];
        if ($this->isPublicCard($meta) && $meta->getCardId() !== null) {
            $payload['cardId'] = $meta->getCardId();
        }

        return $payload;
    }

    /**
     * Выбирает текст по коду действия.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param CardTableRecord|null $table Стол.
     *
     * @return string Текст.
     *
     * @throws CardInvalidException Если действие неизвестно.
     */
    private function text(CardTableCommandMeta $meta, ?CardTableRecord $table): string
    {
        return match ($meta->getAction()) {
            'cardTable.create', 'cardTable.update', 'cardTable.delete', 'cardTable.join',
            'cardTable.leave', 'cardTable.addSeat', 'cardTable.removeSeat' => $this->lifecycleText($meta, $table),
            'cardTable.setReservation', 'cardTable.setSeatDeck', 'cardTable.setSeatSetup',
            'cardTable.setTableSetup', 'cardTable.start', 'cardTable.finish', 'cardTable.setTurn',
            'cardTable.passTurn' => $this->setupText($meta),
            'cardTable.shuffleDeck', 'cardTable.moveCard', 'cardTable.drawTop', 'cardTable.rotateCard',
            'cardTable.flipCard', 'cardTable.transferCard', 'cardTable.dealFromSharedDeck' => $this->cardText($meta),
            'cardTable.setCounter', 'cardTable.adjustCounter', 'cardTable.removeCounter' => $this->counterText($meta),
            'cardTable.setOverride', 'cardTable.removeOverride' => $this->overrideText($meta),
            'cardTable.linkCard', 'cardTable.unlinkCard' => $this->linkText($meta),
            'cardTable.createToken', 'cardTable.deleteToken', 'cardTable.convertToken' => $this->tokenText($meta),
            'cardTable.pushToStack', 'cardTable.popFromStack', 'cardTable.stackToGraveyard' => $this->stackText($meta),
            'cardTable.untapMine', 'cardTable.resetHand', 'cardTable.setRound',
            'cardTable.setPhase' => $this->progressText($meta),
            'cardTable.showHand', 'cardTable.claimOffer', 'cardTable.resolveOfferClaim',
            'cardTable.cancelOffer', 'cardTable.cancelOffers' => $this->offerText($meta),
            default => throw new CardInvalidException('Card table log action is unknown'),
        };
    }

    /**
     * Тексты жизненного цикла и стульев.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param CardTableRecord|null $table Стол.
     *
     * @return string Текст.
     */
    private function lifecycleText(CardTableCommandMeta $meta, ?CardTableRecord $table): string
    {
        return match ($meta->getAction()) {
            'cardTable.create' => sprintf('Создаёт стол «%s»', $this->tableName($meta, $table)),
            'cardTable.update' => sprintf('Переименовывает стол в «%s»', $this->tableName($meta, $table)),
            'cardTable.delete' => sprintf('Отменяет стол «%s»', $this->tableName($meta, $table)),
            'cardTable.join' => sprintf('Занимает стул %d', $this->detailInt($meta, 'position')),
            'cardTable.leave' => sprintf('Освобождает стул %d', $this->detailInt($meta, 'position')),
            'cardTable.addSeat' => sprintf('Добавляет стул %d', $this->detailInt($meta, 'position')),
            default => sprintf('Удаляет стул %d', $this->detailInt($meta, 'position')),
        };
    }

    /**
     * Тексты сетапа, старта/завершения и хода.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function setupText(CardTableCommandMeta $meta): string
    {
        $position = $this->detailInt($meta, 'position');

        return match ($meta->getAction()) {
            'cardTable.setReservation' => $this->detailBool($meta, 'reserved')
                ? sprintf('Назначает резерв на стул %d', $position)
                : sprintf('Снимает резерв со стула %d', $position),
            'cardTable.setSeatDeck' => $this->detailBool($meta, 'hasDeck')
                ? sprintf('Выбирает деку для стула %d', $position)
                : sprintf('Снимает выбор деки у стула %d', $position),
            'cardTable.setSeatSetup' => sprintf('Меняет стартовые карты стула %d', $position),
            'cardTable.setTableSetup' => 'Меняет стартовые карты стола',
            'cardTable.start' => 'Запускает стол',
            'cardTable.finish' => 'Завершает стол',
            'cardTable.passTurn' => $this->detailBool($meta, 'wrapped')
                ? sprintf('Передаёт ход на стул %d, начинается раунд %d', $position, $this->detailInt($meta, 'round'))
                : sprintf('Передаёт ход на стул %d', $position),
            default => sprintf('Передаёт ход на стул %d', $position),
        };
    }

    /**
     * Тексты команд с картами.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function cardText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.shuffleDeck' => 'Перемешивает колоду',
            'cardTable.moveCard' => $this->isPublicCard($meta)
                ? sprintf('Перемещает карту «%s»', $this->cardName($meta))
                : 'Перемещает карту',
            'cardTable.drawTop' => 'Берёт карту из колоды в руку',
            'cardTable.rotateCard' => $this->rotateText($meta),
            'cardTable.flipCard' => $this->isPublicCard($meta)
                ? sprintf('Переворачивает карту «%s» лицом вверх', $this->cardName($meta))
                : 'Переворачивает карту',
            'cardTable.transferCard' => 'Передаёт карту из руки',
            default => 'Раздаёт карту из общей колоды в руку',
        };
    }

    /**
     * Текст поворота/разворота карты.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function rotateText(CardTableCommandMeta $meta): string
    {
        $verb = $this->detailBool($meta, 'rotated') ? 'Поворачивает карту' : 'Разворачивает карту';
        if (!$this->isPublicCard($meta)) {
            return $verb;
        }

        return sprintf('%s «%s»', $verb, $this->cardName($meta));
    }

    /**
     * Тексты счётчиков.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function counterText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.setCounter' => $this->setCounterText($meta),
            'cardTable.adjustCounter' => $this->adjustCounterText($meta),
            default => $this->removeCounterText($meta),
        };
    }

    /**
     * Текст установки счётчика.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function setCounterText(CardTableCommandMeta $meta): string
    {
        $targetType = $this->detailString($meta, 'targetType');
        if ($targetType === 'card') {
            return $this->isPublicCard($meta)
                ? sprintf(
                    'Устанавливает счётчик «%s» = %d на карте «%s»',
                    $this->detailString($meta, 'type'),
                    $this->detailInt($meta, 'count'),
                    $this->cardName($meta),
                )
                : 'Меняет счётчик на скрытой карте';
        }

        if ($targetType === 'zone' && $meta->getVisibility() === 'private') {
            return 'Меняет счётчик на скрытой зоне';
        }

        return sprintf(
            'Устанавливает счётчик «%s» = %d на %s',
            $this->detailString($meta, 'type'),
            $this->detailInt($meta, 'count'),
            $this->targetNoun($targetType),
        );
    }

    /**
     * Текст изменения счётчика.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function adjustCounterText(CardTableCommandMeta $meta): string
    {
        $targetType = $this->detailString($meta, 'targetType');
        if ($targetType === 'card') {
            return $this->isPublicCard($meta)
                ? sprintf(
                    'Изменяет счётчик «%s» на %+d на карте «%s»',
                    $this->detailString($meta, 'type'),
                    $this->detailInt($meta, 'delta'),
                    $this->cardName($meta),
                )
                : 'Изменяет счётчик на скрытой карте';
        }

        if ($targetType === 'zone' && $meta->getVisibility() === 'private') {
            return 'Изменяет счётчик на скрытой зоне';
        }

        return sprintf(
            'Изменяет счётчик «%s» на %+d на %s',
            $this->detailString($meta, 'type'),
            $this->detailInt($meta, 'delta'),
            $this->targetNoun($targetType),
        );
    }

    /**
     * Текст удаления счётчика.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function removeCounterText(CardTableCommandMeta $meta): string
    {
        $targetType = $this->detailString($meta, 'targetType');
        if ($targetType === 'card') {
            return $this->isPublicCard($meta)
                ? sprintf(
                    'Убирает счётчик «%s» с карты «%s»',
                    $this->detailString($meta, 'type'),
                    $this->cardName($meta),
                )
                : 'Убирает счётчик со скрытой карты';
        }

        if ($targetType === 'zone' && $meta->getVisibility() === 'private') {
            return 'Убирает счётчик со скрытой зоны';
        }

        return sprintf(
            'Убирает счётчик «%s» %s',
            $this->detailString($meta, 'type'),
            $this->removeTargetNoun($targetType),
        );
    }

    /**
     * Предлог с названием цели для счётчика.
     *
     * @param string $targetType Вид цели.
     *
     * @return string Фраза.
     */
    private function targetNoun(string $targetType): string
    {
        return match ($targetType) {
            'seat' => 'стуле',
            'zone' => 'зоне',
            default => 'столе',
        };
    }

    /**
     * Предлог с названием цели для удаления счётчика.
     *
     * @param string $targetType Вид цели.
     *
     * @return string Фраза.
     */
    private function removeTargetNoun(string $targetType): string
    {
        return match ($targetType) {
            'seat' => 'со стула',
            'zone' => 'с зоны',
            default => 'со стола',
        };
    }

    /**
     * Тексты оверрайдов.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function overrideText(CardTableCommandMeta $meta): string
    {
        $isPublic = $this->isPublicCard($meta);
        $field = $this->detailString($meta, 'field');
        if ($meta->getAction() === 'cardTable.setOverride') {
            return $isPublic
                ? sprintf('Меняет поле «%s» карты «%s»', $field, $this->cardName($meta))
                : 'Меняет поле скрытой карты';
        }

        return $isPublic
            ? sprintf('Убирает изменение поля «%s» у карты «%s»', $field, $this->cardName($meta))
            : 'Убирает изменение поля скрытой карты';
    }

    /**
     * Тексты связей карт.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function linkText(CardTableCommandMeta $meta): string
    {
        $kind = $this->detailString($meta, 'kind');
        $action = $meta->getAction();
        if ($this->isPublicPair($meta)) {
            return sprintf(
                $this->publicLinkPattern($action, $kind),
                $meta->getRelatedCardName() ?? '',
                $this->cardName($meta),
            );
        }

        return $action === 'cardTable.linkCard'
            ? ($kind === 'embed' ? 'Вкладывает карту' : 'Прикрепляет карту')
            : 'Убирает связь карт';
    }

    /**
     * Шаблон публичной связи.
     *
     * @param string $action Действие.
     * @param string $kind Вид связи.
     *
     * @return string Шаблон sprintf.
     */
    private function publicLinkPattern(string $action, string $kind): string
    {
        if ($action === 'cardTable.unlinkCard') {
            return $kind === 'embed'
                ? 'Извлекает карту «%s» из-под карты «%s»'
                : 'Открепляет карту «%s» от карты «%s»';
        }

        return $kind === 'embed'
            ? 'Вкладывает карту «%s» под карту «%s»'
            : 'Прикрепляет карту «%s» к карте «%s»';
    }

    /**
     * Тексты фишек и копий.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function tokenText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.createToken' => $this->createTokenText($meta),
            'cardTable.deleteToken' => $this->isPublicCard($meta)
                ? sprintf('Удаляет фишку «%s»', $this->cardName($meta))
                : 'Удаляет фишку',
            default => $this->isPublicCard($meta)
                ? sprintf('Превращает фишку «%s» в карту', $this->cardName($meta))
                : 'Превращает фишку в карту',
        };
    }

    /**
     * Текст создания фишки или копии.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function createTokenText(CardTableCommandMeta $meta): string
    {
        $isCopy = $this->detailBool($meta, 'copy');
        if ($this->isPublicCard($meta)) {
            return sprintf($isCopy ? 'Создаёт копию карты «%s»' : 'Создаёт фишку «%s»', $this->cardName($meta));
        }

        $base = $isCopy ? 'Создаёт копию карты' : 'Создаёт фишку';
        $inHand = $this->detailBool($meta, 'inHand') || $this->detailString($meta, 'targetZoneKind') === 'hand';

        return $inHand ? $base . ' в руке' : $base;
    }

    /**
     * Тексты стека.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function stackText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.pushToStack' => $this->isPublicCard($meta)
                ? sprintf('Кладёт карту «%s» в стек', $this->cardName($meta))
                : 'Кладёт карту в стек',
            'cardTable.popFromStack' => $this->isPublicCard($meta)
                ? sprintf('Снимает карту «%s» со стека', $this->cardName($meta))
                : 'Снимает верхнюю карту стека',
            default => $this->stackToGraveyardText($meta),
        };
    }

    /**
     * Текст переноса стека в кладбище.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function stackToGraveyardText(CardTableCommandMeta $meta): string
    {
        $count = $meta->getAffectedCount();
        if ($count === 0) {
            return 'Переносит стек в кладбище';
        }

        if ($this->isPublicCard($meta)) {
            return sprintf('Переносит карту «%s» из стека в кладбище', $this->cardName($meta));
        }

        return $meta->getVisibility() === 'public'
            ? sprintf('Переносит %d карт из стека в кладбище', $count)
            : 'Переносит карты из стека в кладбище';
    }

    /**
     * Тексты массовых команд и прогресса.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function progressText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.untapMine' => $this->untapMineText($meta),
            'cardTable.resetHand' => $this->resetHandText($meta),
            'cardTable.setRound' => sprintf('Устанавливает раунд %d', $this->detailInt($meta, 'round')),
            default => $this->phaseText($meta),
        };
    }

    /**
     * Текст разворота своих карт.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function untapMineText(CardTableCommandMeta $meta): string
    {
        $count = $meta->getAffectedCount();
        if ($count === 0) {
            return 'Разворачивает свои карты';
        }

        if ($this->isPublicCard($meta)) {
            return sprintf('Разворачивает карту «%s»', $this->cardName($meta));
        }

        return $meta->getVisibility() === 'public'
            ? sprintf('Разворачивает %d своих карт', $count)
            : 'Разворачивает свои карты';
    }

    /**
     * Текст сброса руки.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function resetHandText(CardTableCommandMeta $meta): string
    {
        $count = $meta->getAffectedCount();
        $text = 'Сбрасывает руку в кладбище';

        return $count > 0 ? sprintf('%s (%d карт)', $text, $count) : $text;
    }

    /**
     * Текст фазы.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function phaseText(CardTableCommandMeta $meta): string
    {
        $phase = $this->detailString($meta, 'phase');

        return $phase === '' ? 'Очищает фазу' : sprintf('Устанавливает фазу «%s»', $phase);
    }

    /**
     * Тексты показа карт и заявок.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Текст.
     */
    private function offerText(CardTableCommandMeta $meta): string
    {
        return match ($meta->getAction()) {
            'cardTable.showHand' => $this->detailBool($meta, 'faceUp')
                ? 'Показывает карты из руки в открытую'
                : 'Показывает карты из руки рубашкой вниз',
            'cardTable.claimOffer' => 'Оставляет заявку на показанную карту',
            'cardTable.resolveOfferClaim' => $this->detailBool($meta, 'accepted')
                ? 'Подтверждает заявку на показанную карту'
                : 'Отклоняет заявку на показанную карту',
            'cardTable.cancelOffers' => 'Завершает все показы',
            default => 'Убирает показ карты',
        };
    }

    /**
     * Имя стола из записи или деталей удаления.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param CardTableRecord|null $table Стол.
     *
     * @return string Имя.
     */
    private function tableName(CardTableCommandMeta $meta, ?CardTableRecord $table): string
    {
        return $table instanceof CardTableRecord ? $table->getName() : $this->detailString($meta, 'name');
    }

    /**
     * Публично ли видна карта в тексте и вложении.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return bool Признак.
     */
    private function isPublicCard(CardTableCommandMeta $meta): bool
    {
        return $meta->getVisibility() === 'public' && $meta->getCardId() !== null && $meta->getCardName() !== null;
    }

    /**
     * Публично ли видна пара карт связи.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return bool Признак.
     */
    private function isPublicPair(CardTableCommandMeta $meta): bool
    {
        return $this->isPublicCard($meta)
            && $meta->getRelatedCardId() !== null
            && $meta->getRelatedCardName() !== null;
    }

    /**
     * Имя публичной карты.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return string Имя.
     */
    private function cardName(CardTableCommandMeta $meta): string
    {
        return $meta->getCardName() ?? '';
    }

    /**
     * Строковая деталь метаданных.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param string $key Ключ.
     *
     * @return string Значение или пустая строка.
     */
    private function detailString(CardTableCommandMeta $meta, string $key): string
    {
        $value = $meta->getDetails()[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * Целочисленная деталь метаданных.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param string $key Ключ.
     *
     * @return int Значение или 0.
     */
    private function detailInt(CardTableCommandMeta $meta, string $key): int
    {
        $value = $meta->getDetails()[$key] ?? null;

        return is_int($value) ? $value : 0;
    }

    /**
     * Булева деталь метаданных.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param string $key Ключ.
     *
     * @return bool Значение.
     */
    private function detailBool(CardTableCommandMeta $meta, string $key): bool
    {
        return ($meta->getDetails()[$key] ?? false) === true;
    }
}
