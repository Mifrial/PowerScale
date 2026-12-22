<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Service\CardTableJournalFormatter;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardTableJournalFormatterTest extends TestCase
{
    private CardTableJournalFormatter $formatter;

    /**
     * Готовит форматер.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->formatter = new CardTableJournalFormatter();
    }

    /**
     * Публичные команды всех 38 действий: точный текст и вложение с cardId.
     *
     * @return void
     */
    public function testPublicMatrix(): void
    {
        $table = $this->table();
        $expectations = [
            ['cardTable.create', [], 'Создаёт стол «Стол»', 'table', null],
            ['cardTable.update', [], 'Переименовывает стол в «Стол»', 'table', null],
            ['cardTable.delete', ['details' => ['name' => 'Стол']], 'Отменяет стол «Стол»', 'table', null],
            ['cardTable.join', ['position' => 2], 'Занимает стул 2', 'table', null],
            ['cardTable.leave', ['position' => 2], 'Освобождает стул 2', 'table', null],
            ['cardTable.addSeat', ['position' => 3], 'Добавляет стул 3', 'table', null],
            ['cardTable.removeSeat', ['position' => 3], 'Удаляет стул 3', 'table', null],
            ['cardTable.setReservation', ['position' => 2, 'reserved' => true], 'Назначает резерв на стул 2', 'table', null],
            ['cardTable.setReservation', ['position' => 2, 'reserved' => false], 'Снимает резерв со стула 2', 'table', null],
            ['cardTable.setSeatDeck', ['position' => 2, 'hasDeck' => true], 'Выбирает деку для стула 2', 'table', null],
            ['cardTable.setSeatDeck', ['position' => 2, 'hasDeck' => false], 'Снимает выбор деки у стула 2', 'table', null],
            ['cardTable.setSeatSetup', ['position' => 2], 'Меняет стартовые карты стула 2', 'table', null],
            ['cardTable.setTableSetup', [], 'Меняет стартовые карты стола', 'table', null],
            ['cardTable.start', [], 'Запускает стол', 'table', null],
            ['cardTable.finish', [], 'Завершает стол', 'table', null],
            ['cardTable.shuffleDeck', [], 'Перемешивает колоду', 'table', null],
            ['cardTable.moveCard', [], 'Перемещает карту «Меч»', 'card', 44],
            ['cardTable.drawTop', [], 'Берёт карту из колоды в руку', 'table', null],
            ['cardTable.rotateCard', ['rotated' => true], 'Поворачивает карту «Меч»', 'card', 44],
            ['cardTable.rotateCard', ['rotated' => false], 'Разворачивает карту «Меч»', 'card', 44],
            ['cardTable.flipCard', ['faceUp' => true], 'Переворачивает карту «Меч» лицом вверх', 'card', 44],
            ['cardTable.transferCard', [], 'Передаёт карту из руки', 'table', null],
            ['cardTable.dealFromSharedDeck', [], 'Раздаёт карту из общей колоды в руку', 'table', null],
            ['cardTable.setTurn', ['position' => 2], 'Передаёт ход на стул 2', 'table', null],
            ['cardTable.passTurn', ['position' => 2, 'round' => 1, 'wrapped' => false], 'Передаёт ход на стул 2', 'table', null],
            ['cardTable.passTurn', ['position' => 1, 'round' => 2, 'wrapped' => true], 'Передаёт ход на стул 1, начинается раунд 2', 'table', null],
            ['cardTable.setCounter', ['targetType' => 'card', 'type' => 'hp', 'count' => 3], 'Устанавливает счётчик «hp» = 3 на карте «Меч»', 'card', 44],
            ['cardTable.adjustCounter', ['targetType' => 'card', 'type' => 'hp', 'delta' => 2], 'Изменяет счётчик «hp» на +2 на карте «Меч»', 'card', 44],
            ['cardTable.removeCounter', ['targetType' => 'card', 'type' => 'hp'], 'Убирает счётчик «hp» с карты «Меч»', 'card', 44],
            ['cardTable.setOverride', ['field' => 'attack'], 'Меняет поле «attack» карты «Меч»', 'card', 44],
            ['cardTable.removeOverride', ['field' => 'attack'], 'Убирает изменение поля «attack» у карты «Меч»', 'card', 44],
            ['cardTable.linkCard', ['kind' => 'attach', 'relatedCard' => ['id' => 45, 'definitionId' => 6, 'publicFace' => true]], 'Прикрепляет карту «Щит» к карте «Меч»', 'card', 44],
            ['cardTable.linkCard', ['kind' => 'embed', 'relatedCard' => ['id' => 45, 'definitionId' => 6, 'publicFace' => true]], 'Вкладывает карту «Щит» под карту «Меч»', 'card', 44],
            ['cardTable.unlinkCard', ['kind' => 'attach', 'relatedCard' => ['id' => 45, 'definitionId' => 6, 'publicFace' => true]], 'Открепляет карту «Щит» от карты «Меч»', 'card', 44],
            ['cardTable.unlinkCard', ['kind' => 'embed', 'relatedCard' => ['id' => 45, 'definitionId' => 6, 'publicFace' => true]], 'Извлекает карту «Щит» из-под карты «Меч»', 'card', 44],
            ['cardTable.createToken', ['copy' => false], 'Создаёт фишку «Меч»', 'card', 44],
            ['cardTable.createToken', ['copy' => true], 'Создаёт копию карты «Меч»', 'card', 44],
            ['cardTable.deleteToken', [], 'Удаляет фишку «Меч»', 'card', 44],
            ['cardTable.convertToken', [], 'Превращает фишку «Меч» в карту', 'card', 44],
            ['cardTable.pushToStack', [], 'Кладёт карту «Меч» в стек', 'card', 44],
            ['cardTable.popFromStack', [], 'Снимает карту «Меч» со стека', 'card', 44],
            ['cardTable.stackToGraveyard', [], 'Переносит карту «Меч» из стека в кладбище', 'card', 44],
            ['cardTable.stackToGraveyard', ['affected' => 0], 'Переносит стек в кладбище', 'table', null],
            ['cardTable.untapMine', [], 'Разворачивает карту «Меч»', 'card', 44],
            ['cardTable.untapMine', ['affected' => 0], 'Разворачивает свои карты', 'table', null],
            ['cardTable.resetHand', ['affected' => 2, 'private' => true], 'Сбрасывает руку в кладбище (2 карт)', 'table', null],
            ['cardTable.setRound', ['round' => 3], 'Устанавливает раунд 3', 'table', null],
            ['cardTable.setPhase', ['phase' => 'Ход'], 'Устанавливает фазу «Ход»', 'table', null],
            ['cardTable.setPhase', ['phase' => ''], 'Очищает фазу', 'table', null],
        ];
        foreach ($expectations as [$action, $draft, $text, $attachmentKind, $cardId]) {
            $this->assertFormat($action, $draft, $table, $text, $attachmentKind, $cardId);
        }
    }

    /**
     * Скрытые и приватные команды: без имени/карты/поля/типа/числа и A(table).
     *
     * @return void
     */
    public function testPrivateAndHiddenMatrix(): void
    {
        $table = $this->table();
        $hiddenCard = [
            'visibility' => 'public',
            'card' => ['id' => 44, 'definitionId' => 5, 'publicFace' => false],
        ];
        $cases = [
            ['cardTable.moveCard', $hiddenCard, 'Перемещает карту'],
            ['cardTable.rotateCard', $hiddenCard + ['details' => ['rotated' => true]], 'Поворачивает карту'],
            ['cardTable.rotateCard', $hiddenCard + ['details' => ['rotated' => false]], 'Разворачивает карту'],
            ['cardTable.flipCard', $hiddenCard + ['details' => ['faceUp' => false]], 'Переворачивает карту'],
            ['cardTable.setCounter', ['details' => ['targetType' => 'card', 'type' => 'hp', 'count' => 3]] + $hiddenCard, 'Меняет счётчик на скрытой карте'],
            ['cardTable.adjustCounter', ['details' => ['targetType' => 'card', 'type' => 'hp', 'delta' => 2]] + $hiddenCard, 'Изменяет счётчик на скрытой карте'],
            ['cardTable.removeCounter', ['details' => ['targetType' => 'card', 'type' => 'hp']] + $hiddenCard, 'Убирает счётчик со скрытой карты'],
            ['cardTable.setOverride', $hiddenCard + ['details' => ['field' => 'attack']], 'Меняет поле скрытой карты'],
            ['cardTable.removeOverride', $hiddenCard + ['details' => ['field' => 'attack']], 'Убирает изменение поля скрытой карты'],
            ['cardTable.linkCard', $hiddenCard + ['details' => ['kind' => 'attach']], 'Прикрепляет карту'],
            ['cardTable.linkCard', $hiddenCard + ['details' => ['kind' => 'embed']], 'Вкладывает карту'],
            ['cardTable.unlinkCard', $hiddenCard + ['details' => ['kind' => 'embed']], 'Убирает связь карт'],
            ['cardTable.createToken', $hiddenCard + ['details' => ['copy' => false, 'targetZoneKind' => 'hand']], 'Создаёт фишку в руке'],
            ['cardTable.createToken', $hiddenCard + ['details' => ['copy' => true, 'targetZoneKind' => 'hand']], 'Создаёт копию карты в руке'],
            ['cardTable.createToken', $hiddenCard + ['details' => ['copy' => false, 'targetZoneKind' => 'table']], 'Создаёт фишку'],
            ['cardTable.deleteToken', $hiddenCard, 'Удаляет фишку'],
            ['cardTable.convertToken', $hiddenCard, 'Превращает фишку в карту'],
            ['cardTable.pushToStack', $hiddenCard, 'Кладёт карту в стек'],
            ['cardTable.popFromStack', $hiddenCard, 'Снимает верхнюю карту стека'],
            ['cardTable.stackToGraveyard', $hiddenCard + ['affected' => 2, 'private' => true], 'Переносит карты из стека в кладбище'],
            ['cardTable.stackToGraveyard', $hiddenCard + ['affected' => 3], 'Переносит 3 карт из стека в кладбище'],
            ['cardTable.untapMine', $hiddenCard + ['affected' => 2, 'private' => true], 'Разворачивает свои карты'],
            ['cardTable.untapMine', $hiddenCard + ['affected' => 3], 'Разворачивает 3 своих карт'],
            ['cardTable.setCounter', ['details' => ['targetType' => 'zone', 'type' => 'hp', 'count' => 3], 'private' => true], 'Меняет счётчик на скрытой зоне'],
            ['cardTable.removeCounter', ['details' => ['targetType' => 'zone', 'type' => 'hp'], 'private' => true], 'Убирает счётчик со скрытой зоны'],
            ['cardTable.setCounter', ['details' => ['targetType' => 'table', 'type' => 'hp', 'count' => 3]], 'Устанавливает счётчик «hp» = 3 на столе'],
            ['cardTable.removeCounter', ['details' => ['targetType' => 'seat', 'type' => 'hp']], 'Убирает счётчик «hp» со стула'],
        ];
        foreach ($cases as [$action, $draft, $text]) {
            $this->assertFormat($action, $draft, $table, $text, 'table', null);
        }
    }

    /**
     * Форматирует и проверяет сообщение по ожиданию.
     *
     * @param string $action Действие.
     * @param array<string, mixed> $draft Черновик.
     * @param CardTableRecord $table Стол.
     * @param string $expectedText Текст.
     * @param string $attachmentKind table|card.
     * @param int|null $expectedCardId Ожидаемый cardId.
     *
     * @return void
     */
    private function assertFormat(
        string $action,
        array $draft,
        CardTableRecord $table,
        string $expectedText,
        string $attachmentKind,
        ?int $expectedCardId,
    ): void {
        $visibility = ($draft['private'] ?? false) === true || ($draft['visibility'] ?? '') === 'private'
            ? 'private'
            : 'public';
        $card = is_array($draft['card'] ?? null) ? $draft['card'] : null;
        if ($card === null && $attachmentKind === 'card' && $expectedCardId !== null && $visibility === 'public') {
            $card = ['id' => $expectedCardId, 'definitionId' => 5, 'publicFace' => true];
        }

        $isPublicCard = $visibility === 'public' && $card !== null && ($card['publicFace'] ?? false) === true;
        $related = is_array($draft['relatedCard'] ?? null) ? $draft['relatedCard'] : null;
        if ($related === null && $isPublicCard && in_array($action, ['cardTable.linkCard', 'cardTable.unlinkCard'], true)) {
            $related = ['id' => 45, 'definitionId' => 6, 'publicFace' => true];
        }

        $isPublicRelated = $visibility === 'public' && $related !== null && ($related['publicFace'] ?? false) === true;
        $reservedKeys = array_flip(['visibility', 'card', 'relatedCard', 'affected', 'private', 'details']);
        $details = is_array($draft['details'] ?? null)
            ? $draft['details']
            : array_diff_key($draft, $reservedKeys);
        $meta = new CardTableCommandMeta(
            $action,
            7,
            3,
            4,
            $visibility,
            is_int($draft['affected'] ?? null) ? $draft['affected'] : 1,
            $isPublicCard ? $card['id'] : null,
            $isPublicCard ? 'Меч' : null,
            $details,
            $isPublicRelated ? $related['id'] : null,
            $isPublicRelated ? 'Щит' : null,
        );
        $formatted = $this->formatter->format($meta, $action === 'cardTable.delete' ? null : $table);
        self::assertSame($expectedText, $formatted['content']);
        $attachment = $formatted['attachments'][0];
        self::assertSame('card_table', $attachment['type']);
        self::assertSame(7, $attachment['payload']['tableId']);
        if ($attachmentKind === 'card') {
            self::assertSame($expectedCardId, $attachment['payload']['cardId']);
        } else {
            self::assertArrayNotHasKey('cardId', $attachment['payload']);
            self::assertSame(['tableId'], array_keys($attachment['payload']));
        }
        self::assertStringNotContainsString('definition', (string) json_encode($formatted));
        self::assertStringNotContainsString('http', (string) json_encode($formatted));
    }

    /**
     * Стол для шаблонов.
     *
     * @return CardTableRecord Запись.
     */
    private function table(): CardTableRecord
    {
        return CardTableRecord::fromNormalized([
            'id' => 7,
            'host_id' => 3,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => TableStatus::RUNNING->value,
            'chat_id' => 9,
            'version' => 4,
            'turn_seat_id' => 1,
            'round' => 1,
            'phase' => '',
            'hot_seat' => false,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }
}
