import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableZoneEntry } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneEntry';
import type { CardTableZoneBlock } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneBlock';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';

/**
 * Группировка поля боя: карты, укрытые/вложенные по связям, и автоматические
 * стопки полностью одинаковых токенов. Только представление: ни карты,
 * ни связи не меняются.
 */
export class CardTableGroupService {
  /**
   * Слоты зоны без разворота групп.
   *
   * @param links Видимые связи стола.
   * @param zone Зона.
   */
  getZoneEntries(links: CardLinkView[], zone: CardTableZone): CardTableZoneEntry[] {
    const cards = cardTableBoardService.getZoneCards(zone);
    if (zone.kind !== 'battlefield') return cards.map((card) => this.getCardEntry(card));

    const byId = new Map(cards.map((card) => [card.id, card]));
    const zoneLinks = this.sortLinks(
      links.filter((link) => byId.has(link.parentInstanceId) && byId.has(link.childInstanceId)),
    );
    const linksByParent = new Map<number, CardLinkView[]>();
    const parentsByChild = new Map<number, Set<number>>();
    for (const link of zoneLinks) {
      const children = linksByParent.get(link.parentInstanceId) ?? [];
      children.push(link);
      linksByParent.set(link.parentInstanceId, children);
      const parents = parentsByChild.get(link.childInstanceId) ?? new Set<number>();
      parents.add(link.parentInstanceId);
      parentsByChild.set(link.childInstanceId, parents);
    }

    const groupedIds = new Set<number>();
    const linkGroups = new Map<number, CardTableZoneEntry>();
    for (const card of cards) {
      if ((linksByParent.get(card.id)?.length ?? 0) === 0) continue;
      // Карта с единственным родителем сама станет участником его группы.
      if ((parentsByChild.get(card.id)?.size ?? 0) === 1) continue;
      const members: CardInstanceView[] = [];
      const linkKinds = new Set<CardLinkKind>();
      const seen = new Set<number>([card.id]);
      this.collectMembers(card.id, byId, linksByParent, parentsByChild, groupedIds, seen, members, linkKinds);
      if (members.length > 0) {
        linkGroups.set(card.id, {
          card,
          members,
          kind: 'links',
          linkKinds: [...linkKinds],
          groupOwnerId: null,
        });
      }
    }

    const usedIds = new Set<number>([...groupedIds, ...linkGroups.keys()]);
    const tokenStacks = new Map<string, CardInstanceView[]>();
    for (const card of cards) {
      if (usedIds.has(card.id) || !card.isToken) continue;
      const tokenKey = this.getTokenKey(card);
      const stack = tokenStacks.get(tokenKey) ?? [];
      stack.push(card);
      tokenStacks.set(tokenKey, stack);
    }

    const entries: CardTableZoneEntry[] = [];
    for (const card of cards) {
      if (groupedIds.has(card.id)) continue;
      const linkGroup = linkGroups.get(card.id);
      if (linkGroup) {
        entries.push(linkGroup);
        continue;
      }
      const tokenStack = card.isToken ? (tokenStacks.get(this.getTokenKey(card)) ?? []) : [];
      if (tokenStack.length > 1) {
        if (tokenStack[0]?.id !== card.id) continue;
        entries.push({
          card,
          members: tokenStack.slice(1),
          kind: 'tokens',
          linkKinds: [],
          groupOwnerId: null,
        });
        continue;
      }
      entries.push(this.getCardEntry(card));
    }

    return entries;
  }

  /**
   * Слоты зоны с развёрнутыми группами: участники идут отдельными плитками
   * сразу после карты-якоря, чтобы ими можно было действовать по отдельности.
   *
   * @param links Видимые связи стола.
   * @param zone Зона.
   * @param expandedGroupIds Развёрнутые якоря.
   */
  getVisibleEntries(
    links: CardLinkView[],
    zone: CardTableZone,
    expandedGroupIds: ReadonlySet<number>,
  ): CardTableZoneEntry[] {
    const entries: CardTableZoneEntry[] = [];
    for (const entry of this.getZoneEntries(links, zone)) {
      entries.push(entry);
      if (entry.kind === 'card' || !expandedGroupIds.has(entry.card.id)) continue;
      for (const member of entry.members) {
        entries.push({
          card: member,
          members: [],
          kind: entry.kind,
          linkKinds: [],
          groupOwnerId: entry.card.id,
        });
      }
    }

    return entries;
  }

  /**
   * Блоки зоны для отображения: одиночные слоты и развёрнутые группы вместе.
   *
   * @param entries Плоский список видимых слотов.
   */
  getZoneBlocks(entries: CardTableZoneEntry[]): CardTableZoneBlock[] {
    const blocks: CardTableZoneBlock[] = [];
    let index = 0;
    while (index < entries.length) {
      const anchor = entries[index];
      if (anchor === undefined) break;
      const members: CardTableZoneEntry[] = [];
      let next = index + 1;
      while (next < entries.length && entries[next]?.groupOwnerId === anchor.card.id) {
        const member = entries[next];
        if (member === undefined) break;
        members.push(member);
        next += 1;
      }
      blocks.push({ anchor, members, startIndex: index });
      index = next;
    }

    return blocks;
  }

  /**
   * Индекс сброса из DOM (по видимым слотам) в полный порядок карт зоны.
   *
   * @param zone Зона.
   * @param entries Видимые слоты в порядке отображения.
   * @param dropIndex Индекс вставки среди слотов или -1.
   */
  resolveVisibleDropIndex(zone: CardTableZone, entries: CardTableZoneEntry[], dropIndex: number): number {
    const cards = cardTableBoardService.getZoneCards(zone);
    if (!Number.isFinite(dropIndex) || dropIndex < 0) return cards.length;
    const entry = entries[Math.trunc(dropIndex)];
    if (entry === undefined) return cards.length;
    const index = cards.findIndex((card) => card.id === entry.card.id);

    return index < 0 ? cards.length : index;
  }

  /**
   * Единый вид одиночного слота.
   *
   * @param card Карта.
   */
  private getCardEntry(card: CardInstanceView): CardTableZoneEntry {
    return { card, members: [], kind: 'card', linkKinds: [], groupOwnerId: null };
  }

  /**
   * Собирает участников группы обходом в глубину.
   *
   * @param parentId Текущий родитель.
   * @param byId Карты зоны.
   * @param linksByParent Связи по родителю.
   * @param parentsByChild Родители по ребёнку.
   * @param groupedIds Уже сгруппированные участники.
   * @param seen Защита от цикла в повреждённых данных.
   * @param members Собранные участники.
   * @param linkKinds Виды связей группы.
   */
  private collectMembers(
    parentId: number,
    byId: Map<number, CardInstanceView>,
    linksByParent: Map<number, CardLinkView[]>,
    parentsByChild: Map<number, Set<number>>,
    groupedIds: Set<number>,
    seen: Set<number>,
    members: CardInstanceView[],
    linkKinds: Set<CardLinkKind>,
  ): void {
    for (const link of linksByParent.get(parentId) ?? []) {
      const child = byId.get(link.childInstanceId);
      if (child === undefined || seen.has(child.id) || groupedIds.has(child.id)) continue;
      // У карты несколько родителей: она остаётся отдельным слотом и собирает своих детей сама.
      if ((parentsByChild.get(child.id)?.size ?? 0) > 1) continue;
      seen.add(child.id);
      groupedIds.add(child.id);
      members.push(child);
      linkKinds.add(link.kind);
      this.collectMembers(child.id, byId, linksByParent, parentsByChild, groupedIds, seen, members, linkKinds);
    }
  }

  /**
   * Сортировка связей для предсказуемого порядка участников.
   *
   * @param links Связи зоны.
   */
  private sortLinks(links: CardLinkView[]): CardLinkView[] {
    return [...links].sort(
      (left, right) =>
        left.parentInstanceId - right.parentInstanceId ||
        left.kind.localeCompare(right.kind) ||
        left.position - right.position ||
        left.id - right.id,
    );
  }

  /**
   * Ключ «полностью одинаковых» токенов. Источник копии и позиция не входят:
   * они не видны на поле и не меняют облик карты.
   *
   * @param card Токен.
   */
  private getTokenKey(card: CardInstanceView): string {
    const overrides = card.overrides
      .map((override) => [override.field, JSON.stringify(override.value), override.until] as const)
      .sort(
        (left, right) =>
          left[0].localeCompare(right[0]) || left[2].localeCompare(right[2]) || left[1].localeCompare(right[1]),
      );
    const counters = card.counters
      .map((counter) => [counter.type, counter.count] as const)
      .sort((left, right) => left[0].localeCompare(right[0]));

    return JSON.stringify([
      card.definitionId,
      card.faceUp,
      card.rotated,
      card.ownerSeatId,
      card.controllerSeatId,
      overrides,
      counters,
    ]);
  }
}
