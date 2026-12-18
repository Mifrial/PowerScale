import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';
import type { CardTableSeatCreate } from '@/modules/Cards/CardTable/Dto/CardTableSeatCreate';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

interface SetupReadiness {
  ready: boolean;
  reasons: string[];
}

/** Логика TableSetup: поиск ручных зон, лимиты, готовность и payload. */
export class CardTableSetupService {
  getMode(manifest: RuleSetManifest, modeCode: string): ManifestMode | null {
    return manifest.modes.find((mode) => mode.code === modeCode) ?? null;
  }

  getManualZones(manifest: RuleSetManifest, modeCode: string, scope: 'seat' | 'table'): ManifestZone[] {
    const mode = this.getMode(manifest, modeCode);
    if (!mode) return [];

    return mode.zones.filter(
      (zone) => zone.active !== false && zone.scope === scope && zone.starting.source === 'manual',
    );
  }

  getStartingZones(manifest: RuleSetManifest, modeCode: string, scope: 'seat' | 'table'): ManifestZone[] {
    const mode = this.getMode(manifest, modeCode);
    if (!mode) return [];

    return mode.zones.filter((zone) => zone.active !== false && zone.scope === scope);
  }

  getZoneLimit(zone: ManifestZone): { min: number; max: number } {
    return { min: zone.starting.min ?? 0, max: zone.starting.max ?? 0 };
  }

  getSelectedIds(zones: TableSetupZoneChoice[], zoneCode: string): number[] {
    return zones.find((zone) => zone.zoneCode === zoneCode)?.definitionIds ?? [];
  }

  canAddDefinition(
    manifest: RuleSetManifest,
    modeCode: string,
    scope: 'seat' | 'table',
    zoneCode: string,
    definition: CardDefinition,
    selectedIds: number[],
  ): boolean {
    const zone = this.getManualZones(manifest, modeCode, scope).find((entry) => entry.code === zoneCode);
    if (!zone) return false;
    const { max } = this.getZoneLimit(zone);
    if (selectedIds.length >= max) return false;
    if (!definition.active || definition.ruleset !== manifest.code) return false;
    if (definition.form === 'typed') {
      const types = new Map(manifest.types.map((type) => [type.code, type]));
      if (definition.types.some((typeCode) => !types.get(typeCode) || types.get(typeCode)?.active === false)) {
        return false;
      }
    }

    return true;
  }

  addDefinition(
    manifest: RuleSetManifest,
    modeCode: string,
    scope: 'seat' | 'table',
    zoneCode: string,
    definition: CardDefinition,
    zones: TableSetupZoneChoice[],
  ): TableSetupZoneChoice[] {
    const selected = this.getSelectedIds(zones, zoneCode);
    if (!this.canAddDefinition(manifest, modeCode, scope, zoneCode, definition, selected)) return zones;
    const next = [...selected, definition.id];
    const without = zones.filter((zone) => zone.zoneCode !== zoneCode);

    return [...without, { zoneCode, definitionIds: next }];
  }

  removeDefinition(zoneCode: string, definitionId: number, zones: TableSetupZoneChoice[]): TableSetupZoneChoice[] {
    return zones
      .map((zone) => {
        if (zone.zoneCode !== zoneCode) return zone;
        const definitionIds = [...zone.definitionIds];
        const index = definitionIds.lastIndexOf(definitionId);
        if (index >= 0) definitionIds.splice(index, 1);

        return { ...zone, definitionIds };
      })
      .filter((zone) => zone.definitionIds.length > 0);
  }

  removeDefinitionAt(zoneCode: string, position: number, zones: TableSetupZoneChoice[]): TableSetupZoneChoice[] {
    return zones
      .map((zone) => {
        if (zone.zoneCode !== zoneCode) return zone;
        const definitionIds = [...zone.definitionIds];
        if (position >= 0 && position < definitionIds.length) definitionIds.splice(position, 1);

        return { ...zone, definitionIds };
      })
      .filter((zone) => zone.definitionIds.length > 0);
  }

  buildSeatChoices(detail: CardTableDetail, seatId: number): TableSetupZoneChoice[] {
    const seat = detail.setup?.seats.find((entry) => entry.seatId === seatId);

    return seat ? cloneData(seat.zones) : [];
  }

  buildTableChoices(detail: CardTableDetail): TableSetupZoneChoice[] {
    return detail.setup ? cloneData(detail.setup.tableZones) : [];
  }

  needsDeck(manifest: RuleSetManifest, modeCode: string): boolean {
    const mode = this.getMode(manifest, modeCode);
    if (!mode) return false;
    if (mode.deck) return true;

    return mode.zones.some(
      (zone) =>
        zone.active !== false &&
        zone.scope === 'seat' &&
        (zone.starting.source === 'seatDeck' || zone.starting.source === 'drawFromDeck'),
    );
  }

  private deckSourceCount(manifest: RuleSetManifest, modeCode: string): number {
    const mode = this.getMode(manifest, modeCode);
    if (!mode) return 0;

    return mode.zones.filter(
      (zone) =>
        zone.active !== false && zone.scope === 'seat' && zone.kind === 'deck' && zone.starting.source === 'seatDeck',
    ).length;
  }

  private checkManualZones(
    manifest: RuleSetManifest,
    modeCode: string,
    scope: 'seat' | 'table',
    zones: TableSetupZoneChoice[],
    reasons: string[],
    seatId: number | null = null,
    requesterSeatId: number | null = null,
  ): void {
    this.getManualZones(manifest, modeCode, scope).forEach((zone) => {
      // Чужие приватные ручные зоны не попадают в проекцию setup, поэтому не блокируют готовность.
      if (
        scope === 'seat' &&
        seatId !== null &&
        requesterSeatId !== null &&
        seatId !== requesterSeatId &&
        zone.visibility === 'private'
      ) {
        return;
      }

      const count = this.getSelectedIds(zones, zone.code).length;
      const { min, max } = this.getZoneLimit(zone);
      if (count < min) reasons.push(`Зона «${zone.title}»: нужно минимум ${min}`);
      if (count > max) reasons.push(`Зона «${zone.title}»: максимум ${max}`);
    });
  }

  isSeatReady(detail: CardTableDetail, seatId: number, requesterSeatId: number | null = seatId): SetupReadiness {
    const reasons: string[] = [];
    const manifest = detail.manifest;
    const modeCode = detail.table.mode;
    const seat = detail.seats.find((entry) => entry.id === seatId);
    if (!seat) return { ready: false, reasons: ['Стул не найден'] };
    if (!isSeatOccupied(detail, seat)) reasons.push('Стул не занят');
    if (this.needsDeck(manifest, modeCode)) {
      if (this.deckSourceCount(manifest, modeCode) !== 1) reasons.push('Манифест режима не задаёт колоду');
      if (seat.deckId === null) reasons.push('Не выбрана дека');
    }

    const zones = this.buildSeatChoices(detail, seatId);
    this.checkManualZones(manifest, modeCode, 'seat', zones, reasons, seatId, requesterSeatId);

    return { ready: reasons.length === 0, reasons };
  }

  isTableReady(detail: CardTableDetail, userId: number | null | undefined): SetupReadiness {
    const reasons: string[] = [];
    if (userId == null || detail.access !== 'host' || detail.table.hostId !== userId) {
      return { ready: false, reasons: ['Управление стартом доступно хосту'] };
    }

    if (detail.table.status !== 'preparing') reasons.push('Стол уже не в подготовке');
    if (detail.seats.length < 2 || detail.seats.length > 6) reasons.push('Нужно от 2 до 6 стульев');
    employmentCheck(detail.seats, reasons, detail.table.hotSeat);
    if (detail.seats.filter((seat) => isSeatOccupied(detail, seat)).length < 2) {
      reasons.push('Нужно минимум два занятых стула');
    }

    const manifest = detail.manifest;
    if (this.needsDeck(manifest, detail.table.mode)) {
      if (this.deckSourceCount(manifest, detail.table.mode) !== 1) reasons.push('Манифест режима не задаёт колоду');
      detail.seats
        .filter((seat) => isSeatOccupied(detail, seat))
        .forEach((seat) => {
          if (seat.deckId === null) reasons.push(`Стул ${seat.position}: не выбрана дека`);
        });
    }

    this.checkManualZones(manifest, detail.table.mode, 'table', this.buildTableChoices(detail), reasons);
    const mySeatId = detail.mySeatId ?? detail.seats.find((seat) => seat.userId === userId)?.id ?? null;
    detail.seats
      .filter((seat) => isSeatOccupied(detail, seat))
      .forEach((seat) => {
        const seatReasons = this.isSeatReady(detail, seat.id, mySeatId).reasons;
        seatReasons.forEach((reason) => reasons.push(`Стул ${seat.position}: ${reason}`));
      });

    return { ready: reasons.length === 0, reasons };
  }

  buildSeatCreate(reservedUserIds: (number | null)[], hotSeat = false): CardTableSeatCreate[] {
    if (hotSeat) return reservedUserIds.map(() => ({}));

    return reservedUserIds.map((reservedUserId, index) => ({
      reservedUserId: index === 0 ? null : reservedUserId,
    }));
  }
}

function isSeatOccupied(detail: CardTableDetail, seat: CardTableSeat): boolean {
  return detail.table.hotSeat || seat.userId !== null;
}

function employmentCheck(seats: CardTableSeat[], reasons: string[], hotSeat = false): void {
  const hostSeat = seats.find((seat) => seat.position === 1);
  if (!hostSeat || !hostSeat.isHost) reasons.push('Хост должен занимать стул 1');
  if (hotSeat) return;
  if (seats.some((seat) => seat.reservedUserId !== null && seat.userId !== seat.reservedUserId)) {
    reasons.push('Не все резервированные стулья заняты');
  }
}
