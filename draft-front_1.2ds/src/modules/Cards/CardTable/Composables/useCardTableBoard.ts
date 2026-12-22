import { computed, inject, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { CardTableMoveTarget } from '@/modules/Cards/CardTable/Dto/Board/CardTableMoveTarget';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import {
  getSpecTokenDefinitionId,
  getUnlinkLinkId,
  isSpecTokenActionId,
  isUnlinkActionId,
} from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableArrow } from '@/modules/Cards/CardTable/Dto/Board/CardTableArrow';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import type { CardTableDrawTopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDrawTopRequest';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTableCardTileService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCardTileService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableGroupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableGroupService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import { cardTableTokenService } from '@/modules/Cards/CardTable/Service/Instance/cardTableTokenService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';

/**
 * Состояние и команды игровой доски: раскладка, диалоги, drag-and-drop, стек,
 * счётчики хода/раунда и синхронизация открытых окон с detail.
 */
export function useCardTableBoard(
  detail: () => CardTableDetail,
  currentUserId: () => number | null,
  onUpdated: (detail: CardTableDetail) => void,
) {
  const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
  const isSwitching = computed(() => switching?.value === true);
  const mutation = useCardTableMutation(
    onUpdated,
    undefined,
    () => detail().table.version,
    () => detail(),
    () => isSwitching.value,
  );
  const layout = computed(() => cardTableBoardService.getLayout(detail(), currentUserId()));

  const previewCardId = ref<number | null>(null);
  const previewZoneId = ref<number | null>(null);
  const previewPinned = ref(true);
  const previewBack = ref(false);
  const viewerZoneId = ref<number | null>(null);
  const moveOpen = ref(false);
  const moveCardId = ref<number | null>(null);
  const moveZoneId = ref<number | null>(null);
  const moveMode = ref<'all' | 'stack' | 'playFaceDown'>('all');
  const transferOpen = ref(false);
  const transferMode = ref<'transfer' | 'deal'>('transfer');
  const transferTitle = ref('');
  const transferTargets = ref<{ seat: CardTableSeat; zone: CardTableZone }[]>([]);
  const transferCardId = ref<number | null>(null);
  const transferDeckZoneId = ref<number | null>(null);
  const tokenOpen = ref(false);
  const tokenSourceId = ref<number | null>(null);
  const tokenDefinitionId = ref<number | null>(null);
  const overrideOpen = ref(false);
  const overrideCardId = ref<number | null>(null);
  const overrideZoneId = ref<number | null>(null);
  const linkOpen = ref(false);
  const linkCardId = ref<number | null>(null);
  const linkZoneId = ref<number | null>(null);
  const linkKind = ref<CardLinkKind>('attach');
  const counterOpen = ref(false);
  const counterTargetType = ref<CounterTargetType>('card');
  const counterTargetId = ref<number | null>(null);
  const counterTitle = ref('');
  const counterInitialType = ref<string | null>(null);
  const counterInitialCount = ref<number | null>(null);
  const resetOpen = ref(false);
  const resetGraveyardId = ref<number | null>(null);
  const showHandOpen = ref(false);
  const offersOpen = ref(false);
  const dismissedOfferSignature = ref('');
  const arrows = ref<CardTableArrow[]>([]);
  const arrowSourceId = ref<number | null>(null);
  let nextArrowId = 1;

  const previewCard = computed(() =>
    previewCardId.value === null ? null : (findCardWithZone(detail(), previewCardId.value)?.card ?? null),
  );
  const previewZone = computed(() => (previewZoneId.value === null ? null : findZone(detail(), previewZoneId.value)));
  const moveCard = computed(() =>
    moveCardId.value === null ? null : (findCardWithZone(detail(), moveCardId.value)?.card ?? null),
  );
  const moveZone = computed(() => (moveZoneId.value === null ? null : findZone(detail(), moveZoneId.value)));
  const moveTargets = computed<CardTableMoveTarget[]>(() => {
    if (moveCard.value === null || moveZone.value === null) return [];
    const targets = cardTableBoardService.getValidMoveTargets(
      detail(),
      moveCard.value,
      moveZone.value,
      currentUserId(),
    );

    return moveMode.value === 'stack'
      ? targets.filter((target) => target.useStackPush)
      : moveMode.value === 'playFaceDown'
        ? targets.filter((target) => !target.useStackPush && target.zone.kind === 'battlefield')
        : targets.filter((target) => !target.useStackPush);
  });
  const moveTitle = computed(() =>
    moveMode.value === 'stack'
      ? cardTablePresentationService.getStackPushDialogTitle()
      : moveMode.value === 'playFaceDown'
        ? 'Разыграть лицом вниз'
        : cardTablePresentationService.getMoveDialogTitle(),
  );
  const overrideCard = computed(() =>
    overrideCardId.value === null ? null : (findCardWithZone(detail(), overrideCardId.value)?.card ?? null),
  );
  const overrideZone = computed(() =>
    overrideZoneId.value === null ? null : findZone(detail(), overrideZoneId.value),
  );
  const linkCard = computed(() =>
    linkCardId.value === null ? null : (findCardWithZone(detail(), linkCardId.value)?.card ?? null),
  );
  const linkZone = computed(() => (linkZoneId.value === null ? null : findZone(detail(), linkZoneId.value)));
  const counterCounters = computed<Counter[]>(() => {
    const id = counterTargetId.value;
    if (id === null) return [];
    if (counterTargetType.value === 'card') return findCardWithZone(detail(), id)?.card.counters ?? [];
    if (counterTargetType.value === 'zone') return findZone(detail(), id)?.counters ?? [];
    if (counterTargetType.value === 'seat') {
      return detail().seats.find((seat) => seat.id === id)?.counters ?? [];
    }

    return detail().table.counters;
  });
  const ownGraveyards = computed(() => cardTableViewService.getOwnZonesByKind(detail(), currentUserId(), 'graveyard'));
  const claimableOffers = computed(() => cardTableViewService.getClaimableOffers(detail(), currentUserId()));
  const ownedOffers = computed(() => cardTableViewService.getOwnedOffers(detail(), currentUserId()));
  const pendingClaims = computed(() => cardTableViewService.getPendingClaims(detail(), currentUserId()));
  const offerSignature = computed(() =>
    [
      ...claimableOffers.value.map(
        (offer) => `t${offer.id}:${offer.claim?.kind ?? (offer.claimPending ? 'pending' : '')}`,
      ),
      ...ownedOffers.value.map((offer) => `o${offer.id}:${offer.claim?.seatId ?? ''}:${offer.claim?.kind ?? ''}`),
    ]
      .sort()
      .join('|'),
  );
  const offersBadgeCount = computed(() => claimableOffers.value.length + ownedOffers.value.length);

  watch(
    offerSignature,
    (signature) => {
      if (signature === '') {
        offersOpen.value = false;

        return;
      }

      if (signature !== dismissedOfferSignature.value) offersOpen.value = true;
    },
    { immediate: true },
  );

  watch(
    isSwitching,
    (value) => {
      if (value) closeAll();
    },
    { immediate: true },
  );

  watch(
    ownGraveyards,
    (zones) => {
      if (!zones.some((zone) => zone.id === resetGraveyardId.value)) {
        resetGraveyardId.value = zones[0]?.id ?? null;
      }
    },
    { immediate: true },
  );

  watch(
    () => detail().mySeatId,
    (seatId, previous) => {
      if (previous === undefined) return;
      if (seatId !== previous) {
        dismissedOfferSignature.value = '';
        closeAll();
        if (offerSignature.value !== '') offersOpen.value = true;
      }
    },
  );

  watch(detail, (next) => {
    if (previewCardId.value !== null) {
      const found = findCardWithZone(next, previewCardId.value);
      if (found === null || !cardTableBoardService.isCardFaceVisible(found.zone, found.card)) closePreview();
    }
    if (viewerZoneId.value !== null && findZone(next, viewerZoneId.value) === null) viewerZoneId.value = null;
    if (moveCardId.value !== null) {
      const found = findCardWithZone(next, moveCardId.value);
      if (found === null || found.zone.id !== moveZoneId.value) closeMove();
    }
    if (overrideCardId.value !== null) {
      const found = findCardWithZone(next, overrideCardId.value);
      if (found === null || found.zone.id !== overrideZoneId.value) closeOverride();
    }
    if (linkCardId.value !== null) {
      const found = findCardWithZone(next, linkCardId.value);
      if (found === null || found.zone.id !== linkZoneId.value) closeLinks();
    }
    if (counterTargetId.value !== null && counterCounters.value.length === 0 && !isCounterTargetPresent(next)) {
      closeCounter();
    }
  });

  function isCounterTargetPresent(next: CardTableDetail): boolean {
    const id = counterTargetId.value;
    if (id === null) return false;
    if (counterTargetType.value === 'card') return findCardWithZone(next, id) !== null;
    if (counterTargetType.value === 'zone') return findZone(next, id) !== null;
    if (counterTargetType.value === 'seat') return next.seats.some((seat) => seat.id === id);

    return true;
  }

  function setError(message: string): void {
    mutation.error.value = message;
    mutation.conflict.value = false;
  }

  function run(action: () => Promise<CardTableDetail>): void {
    if (isSwitching.value) return;
    if (detail().table.status !== 'running') return;
    void mutation.run(detail().table.id, action);
  }

  function closeAll(): void {
    closePreview();
    viewerZoneId.value = null;
    closeMove();
    transferOpen.value = false;
    tokenOpen.value = false;
    closeOverride();
    closeLinks();
    closeCounter();
    resetOpen.value = false;
    showHandOpen.value = false;
    offersOpen.value = false;
  }

  function startArrow(card: CardInstanceView): void {
    startArrowDrag(card.id);
  }

  function startArrowDrag(cardId: number): void {
    closePreview();
    viewerZoneId.value = null;
    arrowSourceId.value = cardId;
  }

  function addArrow(fromCardId: number, toCardId: number): void {
    if (fromCardId === toCardId) return;
    if (arrows.value.some((arrow) => arrow.fromCardId === fromCardId && arrow.toCardId === toCardId)) return;
    arrows.value = [...arrows.value, { id: nextArrowId++, fromCardId, toCardId }];
  }

  function completeArrow(toCardId: number): void {
    if (arrowSourceId.value === null) return;
    addArrow(arrowSourceId.value, toCardId);
  }

  function completeArrowDrag(fromCardId: number, toCardId: number): void {
    addArrow(fromCardId, toCardId);
    arrowSourceId.value = null;
  }

  function cancelArrow(): void {
    arrowSourceId.value = null;
  }

  function removeArrow(id: number): void {
    arrows.value = arrows.value.filter((arrow) => arrow.id !== id);
  }

  function openPreview(card: CardInstanceView, zone: CardTableZone, pinned = true): void {
    if (!cardTableBoardService.isCardFaceVisible(zone, card)) return;
    previewCardId.value = card.id;
    previewZoneId.value = zone.id;
    previewPinned.value = pinned;
    previewBack.value = false;
  }

  function openZonePreview(zone: CardTableZone): void {
    if (zone.kind !== 'deck' || zone.count === 0) return;
    previewCardId.value = null;
    previewZoneId.value = zone.id;
    previewPinned.value = false;
    previewBack.value = true;
  }

  function leaveZonePreview(zone: CardTableZone): void {
    if (previewPinned.value) return;
    if (previewZoneId.value !== zone.id || !previewBack.value) return;
    closePreview();
  }

  function hoverPreview(card: CardInstanceView, zone: CardTableZone): void {
    openPreview(card, zone, false);
  }

  function leavePreview(card: CardInstanceView): void {
    if (previewPinned.value || previewCardId.value !== card.id) return;
    closePreview();
  }

  function closePreview(): void {
    previewCardId.value = null;
    previewZoneId.value = null;
    previewPinned.value = true;
    previewBack.value = false;
  }

  function openViewer(zone: CardTableZone): void {
    viewerZoneId.value = zone.id;
  }

  function closeViewer(): void {
    viewerZoneId.value = null;
  }

  function openMove(card: CardInstanceView, zone: CardTableZone, mode: 'all' | 'stack' | 'playFaceDown' = 'all'): void {
    moveCardId.value = card.id;
    moveZoneId.value = zone.id;
    moveMode.value = mode;
    moveOpen.value = true;
  }

  function closeMove(): void {
    moveOpen.value = false;
    moveCardId.value = null;
    moveZoneId.value = null;
  }

  function selectMoveTarget(target: CardTableMoveTarget): void {
    const card = moveCard.value;
    if (card === null) return;
    if (target.useStackPush) {
      pushToStack(card.id, target.zone.id);
    } else {
      moveCardAt(card, target.zone, target.position, moveMode.value === 'playFaceDown' ? false : undefined);
    }
  }

  function openTransfer(card: CardInstanceView): void {
    const targets = cardTableCommandService.getTargetHands(
      detail(),
      cardTableViewService.getMySeatId(detail(), currentUserId()),
    );
    if (targets.length === 0) {
      setError('Нет занятых стульев для передачи');

      return;
    }
    transferMode.value = 'transfer';
    transferTitle.value = 'Передать карту из руки';
    transferTargets.value = targets;
    transferCardId.value = card.id;
    transferDeckZoneId.value = null;
    transferOpen.value = true;
  }

  function openDeal(zone: CardTableZone): void {
    const mySeatId = cardTableViewService.getMySeatId(detail(), currentUserId());
    const targets = cardTableCommandService
      .getTargetHands(detail(), mySeatId)
      .filter((target) => cardTableViewService.canDealShared(detail(), zone, target.zone, currentUserId()));
    if (targets.length === 0) {
      setError('Нет рук, куда можно раздать');

      return;
    }
    transferMode.value = 'deal';
    transferTitle.value = 'Раздать карту из общей колоды';
    transferTargets.value = targets;
    transferCardId.value = null;
    transferDeckZoneId.value = zone.id;
    transferOpen.value = true;
  }

  function onTransferTarget(zoneId: number): void {
    transferOpen.value = false;
    if (transferMode.value === 'transfer' && transferCardId.value !== null) {
      const request = cardTableCommandService.buildTransferRequest(detail(), transferCardId.value, zoneId);
      run(() => getCardTableApi().transferCard(request));

      return;
    }
    if (transferMode.value === 'deal' && transferDeckZoneId.value !== null) {
      const request = cardTableCommandService.buildDealRequest(detail(), transferDeckZoneId.value, zoneId);
      run(() => getCardTableApi().dealFromSharedDeck(request));
    }
  }

  function openToken(sourceInstanceId: number | null = null): void {
    tokenDefinitionId.value = null;
    if (sourceInstanceId !== null) {
      const targets = cardTableBoardService.getTokenTargetZones(detail(), currentUserId());
      const source = findCardWithZone(detail(), sourceInstanceId);
      const ownZone = source === null ? undefined : targets.find((zone) => zone.id === source.zone.id);
      const target = ownZone ?? (targets.length === 1 ? targets[0] : undefined);
      if (target !== undefined) {
        const request = cardTableCommandService.buildCreateTokenRequest(detail(), null, sourceInstanceId, target.id);
        run(() => getCardTableApi().createToken(request));

        return;
      }
    }
    tokenSourceId.value = sourceInstanceId;
    tokenOpen.value = true;
  }

  /**
   * Создание фишки из спеки карты: одно поле боя — сразу, несколько — диалог
   * с предвыбранным определением.
   *
   * @param definitionId Определение фишки.
   */
  function openSpecToken(definitionId: number): void {
    tokenSourceId.value = null;
    const targets = cardTableBoardService.getTokenTargetZones(detail(), currentUserId());
    if (targets.length === 0) {
      setError('Нет доступного поля боя для фишки');

      return;
    }
    if (targets.length === 1) {
      const request = cardTableCommandService.buildCreateTokenRequest(detail(), definitionId, null, targets[0].id);
      run(() => getCardTableApi().createToken(request));

      return;
    }
    tokenDefinitionId.value = definitionId;
    tokenOpen.value = true;
  }

  function closeToken(): void {
    tokenOpen.value = false;
    tokenSourceId.value = null;
    tokenDefinitionId.value = null;
  }

  function openOverride(card: CardInstanceView, zone: CardTableZone): void {
    overrideCardId.value = card.id;
    overrideZoneId.value = zone.id;
    overrideOpen.value = true;
  }

  function closeOverride(): void {
    overrideOpen.value = false;
    overrideCardId.value = null;
    overrideZoneId.value = null;
  }

  function openLinks(card: CardInstanceView, zone: CardTableZone, kind: CardLinkKind = 'attach'): void {
    linkCardId.value = card.id;
    linkZoneId.value = zone.id;
    linkKind.value = kind;
    linkOpen.value = true;
  }

  function closeLinks(): void {
    linkOpen.value = false;
    linkCardId.value = null;
    linkZoneId.value = null;
  }

  function openCounter(
    targetType: CounterTargetType,
    targetId: number | null,
    title: string,
    initialType: string | null = null,
    initialCount: number | null = null,
  ): void {
    counterTargetType.value = targetType;
    counterTargetId.value = targetId;
    counterTitle.value = title;
    counterInitialType.value = initialType;
    counterInitialCount.value = initialCount;
    counterOpen.value = true;
  }

  function closeCounter(): void {
    counterOpen.value = false;
    counterTargetId.value = null;
    counterInitialType.value = null;
    counterInitialCount.value = null;
  }

  function onCounter(card: CardInstanceView, _zone: CardTableZone, type: string): void {
    const stored = card.counters.find((counter) => counter.type === type) ?? null;
    const stat = cardTableCardTileService
      .getTileModel(detail(), card)
      .counterStats.find((field) => field.code === type);
    const parsed = stat ? Number.parseInt(stat.text, 10) : Number.NaN;
    const initialCount = stored?.count ?? (Number.isFinite(parsed) ? parsed : null);
    openCounter('card', card.id, cardTablePresentationService.getCardCountersTitle(), type, initialCount);
  }

  function openReset(): void {
    resetOpen.value = true;
  }

  function confirmReset(): void {
    const hand = cardTableViewService.getOwnZonesByKind(detail(), currentUserId(), 'hand')[0] ?? null;
    if (hand === null || resetGraveyardId.value === null) return;
    const request = cardTableCommandService.buildResetHandRequest(detail(), hand.id, resetGraveyardId.value);
    resetOpen.value = false;
    run(() => getCardTableApi().resetHand(request));
  }

  function openShowHand(): void {
    showHandOpen.value = true;
  }

  function closeShowHand(): void {
    showHandOpen.value = false;
  }

  function showHand(cardIds: number[], targetSeatId: number | null, faceUp: boolean): void {
    if (cardIds.length === 0) return;
    const request = cardTableCommandService.buildShowHandRequest(detail(), cardIds, targetSeatId, faceUp);
    showHandOpen.value = false;
    run(() => getCardTableApi().showHand(request));
  }

  function openOffers(): void {
    dismissedOfferSignature.value = '';
    offersOpen.value = true;
  }

  function closeOffers(): void {
    dismissedOfferSignature.value = offerSignature.value;
    offersOpen.value = false;
  }

  function claimOffer(offerId: number, kind: 'take' | 'play'): void {
    const request = cardTableCommandService.buildClaimOfferRequest(detail(), offerId, kind);
    run(() => getCardTableApi().claimOffer(request));
  }

  function resolveOfferClaim(offerId: number, accept: boolean): void {
    const request = cardTableCommandService.buildResolveOfferClaimRequest(detail(), offerId, accept);
    run(() => getCardTableApi().resolveOfferClaim(request));
  }

  function cancelOffer(offerId: number): void {
    const request = cardTableCommandService.buildCancelOfferRequest(detail(), offerId);
    run(() => getCardTableApi().cancelOffer(request));
  }

  function finishAllOffers(): void {
    const request = cardTableCommandService.buildCancelOffersRequest(detail());
    run(() => getCardTableApi().cancelOffers(request));
  }

  function saveRound(round: number): void {
    if (!Number.isInteger(round) || round < 0) {
      setError('Некорректный раунд');

      return;
    }
    const request = cardTableCommandService.buildSetRoundRequest(detail(), round);
    run(() => getCardTableApi().setRound(request));
  }

  function savePhase(phase: string): void {
    const request = cardTableCommandService.buildSetPhaseRequest(detail(), phase);
    run(() => getCardTableApi().setPhase(request));
  }

  function untapMine(): void {
    const request = cardTableCommandService.buildUntapMineRequest(detail());
    run(() => getCardTableApi().untapMine(request));
  }

  function draw(zone: CardTableZone): void {
    const hand = cardTableCommandService.getOwnHandZone(
      detail(),
      cardTableViewService.getMySeatId(detail(), currentUserId()),
    );
    if (hand === null) {
      setError('У стула нет руки');

      return;
    }
    if (!cardTableViewService.canDraw(detail(), zone, hand, currentUserId())) {
      setError('Нельзя взять карту из этой колоды');

      return;
    }
    const beforeIds = new Set(hand.cards.map((card) => card.id));
    const request = cardTableCommandService.buildDrawRequest(detail(), zone.id, hand.id);
    void drawAndPreview(request, beforeIds);
  }

  async function drawAndPreview(request: CardTableDrawTopRequest, beforeIds: Set<number>): Promise<void> {
    const updated = await mutation.run(detail().table.id, () => getCardTableApi().drawTop(request));
    if (updated === null) return;
    const hand = cardTableViewService.getOwnZonesByKind(updated, currentUserId(), 'hand')[0] ?? null;
    const drawn = hand?.cards.find((card) => !beforeIds.has(card.id)) ?? null;
    if (hand !== null && drawn !== null) {
      openPreview(drawn, hand, true);
    } else {
      closePreview();
    }
  }

  function shuffle(zone: CardTableZone): void {
    if (!cardTableViewService.canShuffle(detail(), zone, currentUserId())) {
      setError('Нельзя перемешать эту зону');

      return;
    }
    const request = cardTableCommandService.buildShuffleRequest(detail(), zone.id);
    run(() => getCardTableApi().shuffleDeck(request));
  }

  /**
   * Берёт несколько карт по одной: каждая команда поднимает версию стола,
   * поэтому следующая строится от ответа предыдущей.
   *
   * @param zone Колода.
   * @param count Сколько карт взять.
   */
  async function drawMany(zone: CardTableZone, count: number): Promise<void> {
    let current = detail();
    const total = Math.max(1, Math.trunc(count));
    for (let index = 0; index < total; index += 1) {
      const source = findZone(current, zone.id);
      const hand = cardTableViewService.getOwnZonesByKind(current, currentUserId(), 'hand')[0] ?? null;
      if (source === null || hand === null) break;
      if (!cardTableViewService.canDraw(current, source, hand, currentUserId())) break;
      const request = cardTableCommandService.buildDrawRequest(current, source.id, hand.id);
      const updated = await mutation.run(current.table.id, () => getCardTableApi().drawTop(request), false);
      if (updated === null) {
        if (!mutation.conflict.value) onUpdated(current);

        return;
      }
      current = updated;
    }
    onUpdated(current);
  }

  function moveCardAt(card: CardInstanceView, target: CardTableZone, position: number, faceUp?: boolean): void {
    if (cardTableTokenService.shouldDestroyOnMove(card, target)) {
      const request = cardTableCommandService.buildDeleteTokenRequest(detail(), card.id);
      run(() => getCardTableApi().deleteToken(request));

      return;
    }
    const request = cardTableCommandService.buildMoveRequestAt(detail(), card, target, position, faceUp);
    run(() => getCardTableApi().moveCard(request));
  }

  /**
   * Поворачивает карты по одной: каждая команда поднимает версию стола,
   * поэтому следующая строится от ответа предыдущей. Промежуточные ответы
   * не публикуются, чтобы группа не распадалась на время поворота.
   *
   * @param cardIds Карты.
   * @param rotated Новое состояние поворота.
   */
  async function rotateCards(cardIds: number[], rotated: boolean): Promise<void> {
    let current = detail();
    for (const cardId of cardIds) {
      const request = cardTableCommandService.buildRotateRequest(current, cardId, rotated);
      const updated = await mutation.run(current.table.id, () => getCardTableApi().rotateCard(request), false);
      if (updated === null) {
        if (!mutation.conflict.value) onUpdated(current);

        return;
      }
      current = updated;
    }
    onUpdated(current);
  }

  function pushToStack(cardId: number, stackZoneId: number): void {
    const request = cardTableCommandService.buildPushToStackRequest(detail(), cardId, stackZoneId);
    run(() => getCardTableApi().pushToStack(request));
  }

  function popFromStack(stackZoneId: number, targetZoneId: number): void {
    const request = cardTableCommandService.buildPopFromStackRequest(detail(), stackZoneId, targetZoneId);
    run(() => getCardTableApi().popFromStack(request));
  }

  function stackToGraveyard(stackZoneId: number, graveyardZoneId: number): void {
    const request = cardTableCommandService.buildStackToGraveyardRequest(detail(), stackZoneId, graveyardZoneId);
    run(() => getCardTableApi().stackToGraveyard(request));
  }

  function onDrop(cardId: number, targetZoneId: number, dropIndex: number): void {
    if (isSwitching.value || detail().table.status !== 'running') return;
    const found = findCardWithZone(detail(), cardId);
    const target = findZone(detail(), targetZoneId);
    if (found === null || target === null) return;
    const { card, zone: source } = found;
    if (target.kind === 'stack') {
      if (source.id === target.id) return;
      if (!cardTableViewService.canPushToStack(detail(), card, source, target, currentUserId())) {
        setError('Нельзя положить карту в стек');

        return;
      }
      pushToStack(card.id, target.id);

      return;
    }
    if (!cardTableViewService.canUseZone(detail(), target, currentUserId()) || target.hidden) {
      setError('Нельзя переместить карту в эту зону');

      return;
    }
    if (!cardTableViewService.canMove(detail(), card, source, currentUserId())) {
      setError('Нельзя переместить карту');

      return;
    }
    const sameZone = source.id === target.id;
    const orderedIds = cardTableBoardService.getZoneCards(target).map((entry) => entry.id);
    const position = cardTableBoardService.resolveDropIndex(target, orderedIds, dropIndex, card.id, sameZone);
    const stack =
      !sameZone && source.kind === 'battlefield'
        ? cardTableGroupService
            .getZoneEntries(detail().links, source)
            .find((entry) => entry.kind === 'tokens' && entry.card.id === card.id)
        : undefined;
    if (stack !== undefined) {
      void moveTokenStack(
        stack.card.id,
        stack.members.map((member) => member.id),
        target,
        position,
      );

      return;
    }
    moveCardAt(card, target, position);
  }

  /**
   * Переносит стопку токенов целиком: карты едут по одной, версия стола
   * берётся из ответа предыдущей команды, промежуточные ответы не публикуются.
   *
   * @param anchorId Карта-якорь.
   * @param memberIds Остальные карты стопки.
   * @param target Целевая зона.
   * @param position Позиция вставки.
   */
  async function moveTokenStack(
    anchorId: number,
    memberIds: number[],
    target: CardTableZone,
    position: number,
  ): Promise<void> {
    let current = detail();
    let nextPosition = position;
    for (const cardId of [anchorId, ...memberIds]) {
      const found = findCardWithZone(current, cardId);
      const zone = findZone(current, target.id);
      if (found === null || zone === null) break;
      const updated = await runStackCardMove(current, found.card, zone, Math.min(nextPosition, zone.cards.length));
      if (updated === null) {
        if (!mutation.conflict.value) onUpdated(current);

        return;
      }
      current = updated;
      nextPosition += 1;
    }
    onUpdated(current);
  }

  /**
   * Одна команда переноса карты из стопки: фишка вне поля боя удаляется,
   * остальные карты переносятся как обычно.
   *
   * @param current Актуальное состояние стола.
   * @param card Карта.
   * @param zone Целевая зона.
   * @param position Позиция вставки.
   */
  async function runStackCardMove(
    current: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    position: number,
  ): Promise<CardTableDetail | null> {
    if (cardTableTokenService.shouldDestroyOnMove(card, zone)) {
      const request = cardTableCommandService.buildDeleteTokenRequest(current, card.id);

      return mutation.run(current.table.id, () => getCardTableApi().deleteToken(request), false);
    }
    const request = cardTableCommandService.buildMoveRequestAt(current, card, zone, position);

    return mutation.run(current.table.id, () => getCardTableApi().moveCard(request), false);
  }

  /**
   * Кладёт карту под другую карту: при необходимости переносит в её зону,
   * затем создаёт вложение `embed`. Не атомарно между двумя командами,
   * но обе проверяются правами и CAS.
   *
   * @param cardId Перетаскиваемая карта.
   * @param targetCardId Карта-цель.
   * @param zoneId Зона цели.
   */
  async function onDropUnder(cardId: number, targetCardId: number, zoneId: number): Promise<void> {
    if (isSwitching.value || detail().table.status !== 'running' || cardId === targetCardId) return;
    const target = findCardWithZone(detail(), targetCardId);
    const source = findCardWithZone(detail(), cardId);
    if (target === null || source === null || target.zone.id !== zoneId) return;
    const canLink = cardTableViewService.canLink(
      detail(),
      target.card,
      target.zone,
      source.card,
      source.zone,
      currentUserId(),
    );
    if (!canLink) {
      setError('Нельзя положить карту под эту карту');

      return;
    }
    if (
      detail().links.some(
        (link) => link.parentInstanceId === targetCardId && link.childInstanceId === cardId && link.kind === 'embed',
      )
    ) {
      return;
    }
    if (cardTableLinkService.wouldCreateCycle(detail().links, targetCardId, cardId)) {
      setError('Связь создаст цикл');

      return;
    }
    let current = detail();
    if (source.zone.id !== target.zone.id) {
      const position = Math.max(target.zone.cards.length, target.zone.count);
      const moveRequest = cardTableCommandService.buildMoveRequestAt(current, source.card, target.zone, position);
      const moved = await mutation.run(current.table.id, () => getCardTableApi().moveCard(moveRequest));
      if (moved === null) return;
      current = moved;
    }
    const linkRequest = cardTableCommandService.buildLinkRequest(current, targetCardId, cardId, 'embed');
    await mutation.run(current.table.id, () => getCardTableApi().linkCard(linkRequest));
  }

  function onCardAction(id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone): void {
    if (isSpecTokenActionId(id)) {
      openSpecToken(getSpecTokenDefinitionId(id));

      return;
    }
    if (isUnlinkActionId(id)) {
      const linkId = getUnlinkLinkId(id);
      if (!detail().links.some((link) => link.id === linkId)) return;
      const request = cardTableCommandService.buildUnlinkRequest(detail(), linkId);
      run(() => getCardTableApi().unlinkCard(request));

      return;
    }
    switch (id) {
      case 'preview':
        openPreview(card, zone);
        break;
      case 'move':
        openMove(card, zone, 'all');
        break;
      case 'pushToStack':
        openMove(card, zone, 'stack');
        break;
      case 'rotate': {
        const stack =
          zone.kind === 'battlefield'
            ? cardTableGroupService
                .getZoneEntries(detail().links, zone)
                .find((entry) => entry.kind === 'tokens' && entry.card.id === card.id)
            : undefined;
        const cardIds = stack ? [stack.card.id, ...stack.members.map((member) => member.id)] : [card.id];
        void rotateCards(cardIds, !card.rotated);
        break;
      }
      case 'flip': {
        const request = cardTableCommandService.buildFlipRequest(detail(), card.id, !card.faceUp);
        run(() => getCardTableApi().flipCard(request));
        break;
      }
      case 'playFaceDown':
        openMove(card, zone, 'playFaceDown');
        break;
      case 'transfer':
        openTransfer(card);
        break;
      case 'counters':
        openCounter('card', card.id, cardTablePresentationService.getCardCountersTitle());
        break;
      case 'overrides':
        openOverride(card, zone);
        break;
      case 'links':
        openLinks(card, zone);
        break;
      case 'toGraveyard':
      case 'toExile':
      case 'toHand': {
        const target = cardTableBoardService.getCardDestination(
          detail(),
          card,
          zone,
          currentUserId(),
          id === 'toGraveyard' ? 'graveyard' : id === 'toExile' ? 'exile' : 'hand',
        );
        if (target === null) {
          setError('Нет доступной зоны для переноса');
          break;
        }
        moveCardAt(card, target, target.cards.length);
        break;
      }
      case 'copyToken':
        openToken(card.id);
        break;
      case 'convertToken': {
        const request = cardTableCommandService.buildConvertTokenRequest(detail(), card.id);
        run(() => getCardTableApi().convertToken(request));
        break;
      }
      case 'deleteToken': {
        const request = cardTableCommandService.buildDeleteTokenRequest(detail(), card.id);
        run(() => getCardTableApi().deleteToken(request));
        break;
      }
      case 'arrow':
        startArrow(card);
        break;
      default:
        break;
    }
  }

  function onZoneAction(id: CardTableZoneActionId, zone: CardTableZone): void {
    switch (id) {
      case 'view':
        openViewer(zone);
        break;
      case 'draw':
        draw(zone);
        break;
      case 'shuffle':
        shuffle(zone);
        break;
      case 'deal':
        openDeal(zone);
        break;
      case 'counters':
        openCounter('zone', zone.id, cardTablePresentationService.getZoneCountersTitle());
        break;
      default:
        break;
    }
  }

  return {
    layout,
    mutation,
    isSwitching,
    previewOpen: computed(() => previewZone.value !== null && (previewBack.value || previewCard.value !== null)),
    previewCard,
    previewZone,
    previewBack,
    previewPinned,
    openZonePreview,
    leaveZonePreview,
    openPreview,
    hoverPreview,
    leavePreview,
    closePreview,
    viewerZoneId,
    openViewer,
    closeViewer,
    moveOpen,
    moveCard,
    moveZone,
    moveTargets,
    moveTitle,
    selectMoveTarget,
    closeMove,
    transferOpen,
    transferMode,
    transferTitle,
    transferTargets,
    onTransferTarget,
    tokenOpen,
    tokenSourceId,
    tokenDefinitionId,
    openToken,
    closeToken,
    overrideOpen,
    overrideCard,
    overrideZone,
    closeOverride,
    linkOpen,
    linkCard,
    linkZone,
    linkKind,
    closeLinks,
    counterOpen,
    counterTargetType,
    counterTargetId,
    counterCounters,
    counterTitle,
    counterInitialType,
    counterInitialCount,
    closeCounter,
    onCounter,
    resetOpen,
    resetGraveyardId,
    ownGraveyards,
    openReset,
    confirmReset,
    showHandOpen,
    openShowHand,
    closeShowHand,
    showHand,
    offersOpen,
    offersBadgeCount,
    claimableOffers,
    ownedOffers,
    pendingClaims,
    openOffers,
    closeOffers,
    claimOffer,
    resolveOfferClaim,
    cancelOffer,
    finishAllOffers,
    saveRound,
    savePhase,
    untapMine,
    onCardAction,
    onZoneAction,
    onDrop,
    onDropUnder,
    drawMany,
    popFromStack,
    stackToGraveyard,
    arrows,
    arrowSourceId,
    startArrow,
    startArrowDrag,
    completeArrowDrag,
    addArrow,
    completeArrow,
    cancelArrow,
    removeArrow,
    closeAll,
  };

  function findCardWithZone(
    source: CardTableDetail,
    cardId: number,
  ): { card: CardInstanceView; zone: CardTableZone } | null {
    for (const zone of source.zones) {
      const card = zone.cards.find((entry) => entry.id === cardId);
      if (card) return { card, zone };
    }

    return null;
  }

  function findZone(source: CardTableDetail, zoneId: number): CardTableZone | null {
    return source.zones.find((zone) => zone.id === zoneId) ?? null;
  }
}
