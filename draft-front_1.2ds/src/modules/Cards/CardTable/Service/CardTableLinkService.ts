import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

/**
 * Связи карт: виды, видимый граф, циклы и кандидаты.
 */
export class CardTableLinkService {
  /**
   * Подпись вида связи.
   *
   * @param kind Вид.
   */
  getKindLabel(kind: CardLinkKind): string {
    return CARD_TABLE_LIMITS.linkKindLabels[kind];
  }

  /**
   * Связи, затрагивающие карту.
   *
   * @param detail Стол.
   * @param cardId Карта.
   */
  getVisibleLinksForCard(detail: CardTableDetail, cardId: number): CardLinkView[] {
    return detail.links.filter((link) => link.parentInstanceId === cardId || link.childInstanceId === cardId);
  }

  /**
   * Проверяет, создаст ли ребро цикл в ориентированном графе.
   *
   * @param links Все видимые связи.
   * @param parentId Родитель.
   * @param childId Потомок.
   */
  wouldCreateCycle(links: CardLinkView[], parentId: number, childId: number): boolean {
    if (parentId === childId) return true;
    const visited = new Set<number>();
    const stack = [childId];
    while (stack.length > 0) {
      const node = stack.pop();
      if (node === undefined || visited.has(node)) continue;
      if (node === parentId) return true;
      visited.add(node);
      links.forEach((link) => {
        if (link.parentInstanceId === node) stack.push(link.childInstanceId);
      });
    }

    return false;
  }

  /**
   * Проверяет право создать связь между двумя картами.
   *
   * @param detail Стол.
   * @param parentCard Родитель.
   * @param parentZone Зона родителя.
   * @param childCard Потомок.
   * @param childZone Зона потомка.
   * @param userId Актор.
   */
  canLink(
    detail: CardTableDetail,
    parentCard: CardInstanceView,
    parentZone: CardTableZone,
    childCard: CardInstanceView,
    childZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running' || parentCard.id === childCard.id) return false;

    return (
      cardTableViewService.canActOnCard(detail, parentCard, parentZone, userId) &&
      cardTableViewService.canActOnCard(detail, childCard, childZone, userId)
    );
  }

  /**
   * Проверяет право снять связь.
   *
   * @param detail Стол.
   * @param link Связь.
   * @param userId Актор.
   */
  canUnlink(detail: CardTableDetail, link: CardLinkView, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'running') return false;
    const parent = this.findCard(detail, link.parentInstanceId);
    const child = this.findCard(detail, link.childInstanceId);
    if (!parent || !child) return false;

    return (
      cardTableViewService.canActOnCard(detail, parent.card, parent.zone, userId) &&
      cardTableViewService.canActOnCard(detail, child.card, child.zone, userId)
    );
  }

  /**
   * Карты-кандидаты для связи без дублей и циклов.
   *
   * @param detail Стол.
   * @param cardId Опора связи (родитель).
   * @param kind Вид связи.
   * @param userId Актор.
   */
  getLinkTargets(
    detail: CardTableDetail,
    cardId: number,
    kind: CardLinkKind,
    userId: number | null | undefined,
  ): CardInstanceView[] {
    if (detail.table.status !== 'running') return [];
    const candidates: CardInstanceView[] = [];
    detail.zones.forEach((zone) => {
      if (zone.hidden) return;
      zone.cards.forEach((card) => {
        if (card.id === cardId || card.hidden) return;
        if (!cardTableViewService.canActOnCard(detail, card, zone, userId)) return;
        const duplicate = detail.links.some(
          (link) => link.parentInstanceId === cardId && link.childInstanceId === card.id && link.kind === kind,
        );
        if (duplicate) return;
        if (this.wouldCreateCycle(detail.links, cardId, card.id)) return;
        candidates.push(card);
      });
    });

    return candidates;
  }

  /**
   * Опции выбора карты-кандидата для диалога связи.
   *
   * @param detail Стол.
   * @param cardId Опора связи.
   * @param kind Вид связи.
   * @param userId Актор.
   */
  getLinkTargetOptions(
    detail: CardTableDetail,
    cardId: number,
    kind: CardLinkKind,
    userId: number | null | undefined,
  ): { value: number; title: string }[] {
    return this.getLinkTargets(detail, cardId, kind, userId).map((card) => ({
      value: card.id,
      title: this.getCardTitle(card),
    }));
  }

  /**
   * Подпись действия разрыва связи в меню карты.
   *
   * @param detail Стол.
   * @param link Связь.
   * @param cardId Карта, из меню которой действуют.
   */
  getUnlinkActionLabel(detail: CardTableDetail, link: CardLinkView, cardId: number): string {
    const isChild = link.childInstanceId === cardId;
    const otherId = isChild ? link.parentInstanceId : link.childInstanceId;
    const other = this.findCard(detail, otherId);
    const title = other === null ? `Карта #${otherId}` : this.getCardTitle(other.card);
    if (link.kind === 'embed') return isChild ? `Извлечь из-под «${title}»` : `Извлечь «${title}»`;

    return isChild ? `Открепить от «${title}»` : `Открепить «${title}»`;
  }

  /**
   * Человекочитаемое имя карты.
   *
   * @param card Карта.
   */
  getCardTitle(card: CardInstanceView): string {
    if (card.definition) return card.definition.name;

    return `Карта #${card.id}`;
  }

  /**
   * Находит видимую карту и её зону.
   *
   * @param detail Стол.
   * @param cardId Карта.
   */
  private findCard(detail: CardTableDetail, cardId: number): { card: CardInstanceView; zone: CardTableZone } | null {
    for (const zone of detail.zones) {
      if (zone.hidden) continue;
      const card = zone.cards.find((entry) => entry.id === cardId);
      if (card) return { card, zone };
    }

    return null;
  }
}
