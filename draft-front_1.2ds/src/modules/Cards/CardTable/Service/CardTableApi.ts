import type { CardTableAddSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableAddSeatRequest';
import type { CardTableCancelOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOfferRequest';
import type { CardTableCancelOffersRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOffersRequest';
import type { CardTableClaimOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableClaimOfferRequest';
import type { CardTableDealSharedRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDealSharedRequest';
import type { CardTableDeleteRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDeleteRequest';
import type { CardTableDrawTopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDrawTopRequest';
import type { CardTableFinishRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFinishRequest';
import type { CardTableFlipCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFlipCardRequest';
import type { CardTableJoinRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableJoinRequest';
import type { CardTableLeaveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableLeaveRequest';
import type { CardTableMoveCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableMoveCardRequest';
import type { CardTableRemoveSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRemoveSeatRequest';
import type { CardTableResolveOfferClaimRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResolveOfferClaimRequest';
import type { CardTableRotateCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRotateCardRequest';
import type { CardTableSetReservationRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetReservationRequest';
import type { CardTableSetSeatDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatDeckRequest';
import type { CardTableSetSeatSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatSetupRequest';
import type { CardTableSetTableSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTableSetupRequest';
import type { CardTableSetTurnRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTurnRequest';
import type { CardTableShuffleDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShuffleDeckRequest';
import type { CardTableShowHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShowHandRequest';
import type { CardTableStartRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStartRequest';
import type { CardTableTransferCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTransferCardRequest';
import type { CardTableUpdateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUpdateRequest';
import type { CardTableCounterAdjustRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterAdjustRequest';
import type { CardTableCounterRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterRemoveRequest';
import type { CardTableCounterSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterSetRequest';
import type { CardTableLinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableLinkRequest';
import type { CardTableOverrideRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideRemoveRequest';
import type { CardTableOverrideSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideSetRequest';
import type { CardTableResetHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResetHandRequest';
import type { CardTableSetPhaseRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetPhaseRequest';
import type { CardTableSetRoundRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetRoundRequest';
import type { CardTableStackPopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPopRequest';
import type { CardTableStackPushRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPushRequest';
import type { CardTableStackToGraveyardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackToGraveyardRequest';
import type { CardTableTokenConvertRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenConvertRequest';
import type { CardTableTokenCreateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenCreateRequest';
import type { CardTableTokenDeleteRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenDeleteRequest';
import type { CardTableUnlinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUnlinkRequest';
import type { CardTableUntapMineRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUntapMineRequest';

import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import type { CardTableCreateRequest } from '@/modules/Cards/CardTable/Dto/CardTableCreateRequest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTablePage } from '@/modules/Cards/CardTable/Dto/CardTablePage';
import type { CardTableQuery } from '@/modules/Cards/CardTable/Dto/CardTableQuery';

/** Транспорт карточных столов. */
export class CardTableApi implements ICardTableApi {
  constructor(private readonly engine: Engine) {}

  async findTables(query: CardTableQuery = {}, signal?: AbortSignal): Promise<CardTablePage> {
    return this.requireData(await this.engine.runAction<CardTablePage>('cardTable.findPage', query, signal));
  }

  async getTable(id: number, seatId?: number | null, signal?: AbortSignal): Promise<CardTableDetail> {
    const payload = seatId != null ? { id, seatId } : { id };

    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.get', payload, signal));
  }

  async createTable(request: CardTableCreateRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.create', request, signal));
  }

  async updateTable(request: CardTableUpdateRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.update', request, signal));
  }

  async deleteTable(request: CardTableDeleteRequest, signal?: AbortSignal): Promise<void> {
    const response = await this.engine.runAction<null>('cardTable.delete', request, signal);
    this.requireSuccess(response);
  }

  async joinTable(request: CardTableJoinRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.join', request, signal));
  }

  async leaveTable(request: CardTableLeaveRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.leave', request, signal));
  }

  async addSeat(request: CardTableAddSeatRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.addSeat', request, signal));
  }

  async removeSeat(request: CardTableRemoveSeatRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.removeSeat', request, signal));
  }

  async setReservation(request: CardTableSetReservationRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setReservation', request, signal));
  }

  async setSeatDeck(request: CardTableSetSeatDeckRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setSeatDeck', request, signal));
  }

  async setSeatSetup(request: CardTableSetSeatSetupRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setSeatSetup', request, signal));
  }

  async setTableSetup(request: CardTableSetTableSetupRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setTableSetup', request, signal));
  }

  async startTable(request: CardTableStartRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.start', request, signal));
  }

  async finishTable(request: CardTableFinishRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.finish', request, signal));
  }

  async shuffleDeck(request: CardTableShuffleDeckRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.shuffleDeck', request, signal));
  }

  async moveCard(request: CardTableMoveCardRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.moveCard', request, signal));
  }

  async drawTop(request: CardTableDrawTopRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.drawTop', request, signal));
  }

  async rotateCard(request: CardTableRotateCardRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.rotateCard', request, signal));
  }

  async flipCard(request: CardTableFlipCardRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.flipCard', request, signal));
  }

  async transferCard(request: CardTableTransferCardRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.transferCard', request, signal));
  }

  async dealFromSharedDeck(request: CardTableDealSharedRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(
      await this.engine.runAction<CardTableDetail>('cardTable.dealFromSharedDeck', request, signal),
    );
  }

  async setTurn(request: CardTableSetTurnRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setTurn', request, signal));
  }

  async setCounter(request: CardTableCounterSetRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setCounter', request, signal));
  }

  async adjustCounter(request: CardTableCounterAdjustRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.adjustCounter', request, signal));
  }

  async removeCounter(request: CardTableCounterRemoveRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.removeCounter', request, signal));
  }

  async setOverride(request: CardTableOverrideSetRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setOverride', request, signal));
  }

  async removeOverride(request: CardTableOverrideRemoveRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.removeOverride', request, signal));
  }

  async linkCard(request: CardTableLinkRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.linkCard', request, signal));
  }

  async unlinkCard(request: CardTableUnlinkRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.unlinkCard', request, signal));
  }

  async createToken(request: CardTableTokenCreateRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.createToken', request, signal));
  }

  async deleteToken(request: CardTableTokenDeleteRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.deleteToken', request, signal));
  }

  async convertToken(request: CardTableTokenConvertRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.convertToken', request, signal));
  }

  async pushToStack(request: CardTableStackPushRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.pushToStack', request, signal));
  }

  async popFromStack(request: CardTableStackPopRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.popFromStack', request, signal));
  }

  async stackToGraveyard(request: CardTableStackToGraveyardRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(
      await this.engine.runAction<CardTableDetail>('cardTable.stackToGraveyard', request, signal),
    );
  }

  async untapMine(request: CardTableUntapMineRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.untapMine', request, signal));
  }

  async resetHand(request: CardTableResetHandRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.resetHand', request, signal));
  }

  async setRound(request: CardTableSetRoundRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setRound', request, signal));
  }

  async setPhase(request: CardTableSetPhaseRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.setPhase', request, signal));
  }

  async showHand(request: CardTableShowHandRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.showHand', request, signal));
  }

  async claimOffer(request: CardTableClaimOfferRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.claimOffer', request, signal));
  }

  async resolveOfferClaim(request: CardTableResolveOfferClaimRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(
      await this.engine.runAction<CardTableDetail>('cardTable.resolveOfferClaim', request, signal),
    );
  }

  async cancelOffer(request: CardTableCancelOfferRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.cancelOffer', request, signal));
  }

  async cancelOffers(request: CardTableCancelOffersRequest, signal?: AbortSignal): Promise<CardTableDetail> {
    return this.requireData(await this.engine.runAction<CardTableDetail>('cardTable.cancelOffers', request, signal));
  }

  private requireData<T>(response: ActionResponse<T>): T {
    if (response.success === true && response.data !== null) return response.data;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос стола',
      response.error?.details,
    );
  }

  private requireSuccess(response: ActionResponse<unknown>): void {
    if (response.success === true) return;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос стола',
      response.error?.details,
    );
  }
}
