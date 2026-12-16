import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

/** Человекочитаемые подписи стола, стула, деки и статуса. */
export class CardTablePresentationService {
  getTitle(summary: Pick<CardTableSummary, 'name' | 'ruleset' | 'mode'>, records: RuleSetRecord[]): string {
    const record = records.find((entry) => entry.code === summary.ruleset) ?? null;

    return `${summary.name} · ${cardTableViewService.getTypeLabel(record, summary)}`;
  }

  getTypeLabel(record: RuleSetRecord | null, table: { ruleset: string; mode: string }): string {
    return cardTableViewService.getTypeLabel(record, table);
  }

  getTypeLabelFromManifest(manifest: RuleSetManifest, table: { mode: string }): string {
    const mode = manifest.modes.find((entry) => entry.code === table.mode);

    return `${manifest.title} · ${mode?.title ?? table.mode}`;
  }

  getStatusLabel(status: CardTableSummary['status']): string {
    return CARD_TABLE_LIMITS.statusLabels[status];
  }

  getRelationLabel(relation: CardTableSummary['relation']): string {
    return CARD_TABLE_LIMITS.relationLabels[relation];
  }

  getSeatUserLabel(seat: CardTableSeat): string {
    if (seat.isHost) return 'Хост';
    if (seat.userId !== null) return `Игрок #${seat.userId}`;
    if (seat.reservedUserId !== null) return `Резерв #${seat.reservedUserId}`;

    return 'Свободный стул';
  }

  getDeckLabel(
    deck: Pick<CardDeck, 'name' | 'ownerId'> | null | undefined,
    deckId: number | null,
    currentUserId: number | null | undefined,
  ): string {
    if (deckId === null) return 'Дека не выбрана';
    if (!deck) return `Дека #${deckId}`;
    const owner = deck.ownerId === currentUserId ? 'моя' : 'чужая';

    return `${deck.name} (${owner})`;
  }

  getCounterTypeLabel(manifest: RuleSetManifest, type: string): string {
    const found = manifest.tokenTypes.find((tokenType) => tokenType.code === type);

    return found?.title ?? type;
  }

  getLinkKindLabel(kind: CardLinkKind): string {
    return CARD_TABLE_LIMITS.linkKindLabels[kind];
  }

  getRoundLabel(round: number): string {
    return `Раунд ${round}`;
  }

  getPhaseLabel(phase: string): string {
    return phase.trim() === '' ? 'Фаза не задана' : phase;
  }

  getTurnSeatLabel(detail: CardTableDetail): string {
    if (detail.table.turnSeatId === null) return 'Ход не назначен';
    const seat = detail.seats.find((entry) => entry.id === detail.table.turnSeatId);

    return seat ? `Ходит: стул ${seat.position}` : 'Ход не назначен';
  }

  getTokenLabel(): string {
    return 'Фишка';
  }

  getDestroyMarkerLabel(): string {
    return 'Уничтожить в конце хода';
  }

  getZoneTitle(zone: CardTableZone): string {
    return zone.title || zone.code;
  }

  getHandCountLabel(seat: CardTableSeat): string {
    return `Карт в руке: ${seat.handCount}`;
  }
}
