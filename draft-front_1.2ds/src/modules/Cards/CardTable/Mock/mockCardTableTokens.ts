import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { CardTableTokenConvertRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenConvertRequest';
import type { CardTableTokenCreateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenCreateRequest';
import type { CardTableTokenDeleteRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenDeleteRequest';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableBase } from '@/modules/Cards/CardTable/Mock/mockCardTableBase';
import { mockCardTableValidation } from '@/modules/Cards/CardTable/Mock/mockCardTableValidation';

const {
  invalid,
  denied,
  notFound,
  requireCommandContext,
  instanceOfId,
  zoneOfId,
  requireCardZoneContext,
  canUseZone,
  canActOnCard,
  requireManifest,
  bump,
  buildDetail,
  instancesOfZone,
  sortedInstances,
} = mockCardTableBase;

interface ParsedOverride {
  field: string;
  value: OverrideValue;
  until: string;
}

async function parseOverrides(
  createRequest: CardTableTokenCreateRequest,
  definitionId: number,
): Promise<ParsedOverride[]> {
  const raw = createRequest.overrides;
  if (raw === undefined) return [];
  if (!Array.isArray(raw)) throw invalid('overrides', 'Оверрайды должны быть списком');
  const context = requireCommandContext(createRequest.id, createRequest.expectedVersion, createRequest.seatId ?? null);
  const { record } = requireManifest(context.table, false);
  const seen = new Set<string>();
  const result: ParsedOverride[] = [];
  for (let index = 0; index < raw.length; index += 1) {
    const item: unknown = raw[index];
    if (typeof item !== 'object' || item === null || Array.isArray(item)) {
      throw invalid(`overrides.${index}`, 'Оверрайд должен быть объектом');
    }

    const map = item as Record<string, unknown>;
    const keys = Object.keys(map);
    if (keys.length !== 3 || !('field' in map) || !('value' in map) || !('until' in map)) {
      throw invalid(`overrides.${index}`, 'Некорректные ключи оверрайда');
    }

    const field = mockCardTableValidation.normalizeFieldCode(map.field, `overrides.${index}.field`);
    if (seen.has(field)) throw invalid(`overrides.${index}.field`, 'Поле оверрайда повторяется');
    seen.add(field);
    const normalized = await mockCardTableValidation.validateOverride(
      context.table,
      record.manifest,
      definitionId,
      true,
      field,
      map.value,
      map.until,
      `overrides.${index}.field`,
      `overrides.${index}.value`,
      `overrides.${index}.until`,
    );
    result.push(normalized);
  }

  return result;
}

export const mockCardTableTokens = {
  async createToken(request: CardTableTokenCreateRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const definitionId = request.definitionId ?? null;
    const sourceInstanceId = request.sourceInstanceId ?? null;
    if (definitionId === null && sourceInstanceId === null) {
      throw invalid('definitionId', 'Нужно определение или исходная карта');
    }

    if (definitionId !== null && sourceInstanceId !== null) {
      throw invalid('sourceInstanceId', 'Нельзя указать и определение, и исходную карту');
    }

    const { record } = requireManifest(context.table, false);
    let resolvedDefinitionId: number;
    let source: CardInstance | null = null;
    let ownerSeatId: number | null;
    if (definitionId !== null) {
      const definition = cardSetStore.getDefinitionById(definitionId);
      if (!definition) throw notFound('Определение не найдено');
      const set = cardSetStore.getSetById(definition.setId);
      if (!set) throw notFound('Набор не найден');
      if (!definition.active || !set.active || set.ruleset !== context.table.ruleset) {
        throw invalid('definitionId', 'Определение недоступно для фишки');
      }

      if (definition.form === 'typed') {
        const types = new Map(record.manifest.types.map((type) => [type.code, type]));
        if (definition.types.some((code) => !types.get(code) || types.get(code)?.active === false)) {
          throw invalid('definitionId', 'Тип карты недоступен');
        }

        try {
          getTypeSchemaService().resolve(record.manifest, definition.types, []);
        } catch {
          throw invalid('definitionId', 'Типы карты несовместимы');
        }
      }

      resolvedDefinitionId = definition.id;
      ownerSeatId = context.seat.id;
    } else {
      source = instanceOfId(context.table.id, sourceInstanceId as number);
      const sourceContext = requireCardZoneContext(context.table, source.zoneId);
      if (!canActOnCard(source, sourceContext.manifestZone, sourceContext.zone, context.seat)) {
        throw denied('sourceInstanceId');
      }

      if (source.definitionId === null) throw invalid('sourceInstanceId', 'У исходника нет определения');
      resolvedDefinitionId = source.definitionId;
      ownerSeatId = source.ownerSeatId;
    }

    const targetContext = requireCardZoneContext(context.table, request.targetZoneId);
    if (!canUseZone(targetContext.manifestZone, targetContext.zone, context.seat)) {
      throw denied('targetZoneId');
    }

    if (targetContext.manifestZone.kind === 'deck') throw invalid('targetZoneId', 'В колоду фишку создать нельзя');
    const parsedOverrides = await parseOverrides(request, resolvedDefinitionId);
    const targetCards = sortedInstances(instancesOfZone(targetContext.zone.id));
    const maxPosition = targetCards.reduce((max, card) => Math.max(max, card.position), -1);
    const position = maxPosition + 1;
    if (position > CARD_TABLE_LIMITS.maxCounterCount) throw invalid('targetZoneId', 'Переполнение позиции зоны');
    const newId = cardTableStore.nextInstanceId();
    const instance: CardInstance = {
      id: newId,
      zoneId: targetContext.zone.id,
      definitionId: resolvedDefinitionId,
      sourceInstanceId: source ? source.id : null,
      ownerSeatId,
      controllerSeatId: targetContext.zone.seatId ?? context.seat.id,
      faceUp: targetContext.manifestZone.kind !== 'hand',
      rotated: false,
      isToken: true,
      position,
    };
    cardTableStore.replaceInstances([...cardTableStore.getInstances(), instance]);
    cardTableStore.replaceOverrideRows([
      ...cardTableStore.getOverrideRows(),
      ...parsedOverrides.map((override) => ({
        instanceId: newId,
        field: override.field,
        value: override.value,
        until: override.until,
      })),
    ]);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async deleteToken(request: CardTableTokenDeleteRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.table.id, request.cardId);
    const zone = zoneOfId(context.table.id, card.zoneId);
    const zoneContext = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, zoneContext.manifestZone, zone, context.seat)) throw denied('cardId');
    if (!card.isToken) throw invalid('cardId', 'Удалить можно только фишку');
    const remaining = sortedInstances(instancesOfZone(zone.id)).filter((entry) => entry.id !== card.id);
    cardTableStore.replaceInstances(
      cardTableStore
        .getInstances()
        .filter((entry) => entry.id !== card.id)
        .map((entry) => (entry.sourceInstanceId === card.id ? { ...entry, sourceInstanceId: null } : entry)),
    );
    remaining.forEach((entry, index) => {
      entry.position = index;
    });
    cardTableStore.replaceOverrideRows(cardTableStore.getOverrideRows().filter((row) => row.instanceId !== card.id));
    cardTableStore.replaceCounterRows(
      cardTableStore
        .getCounterRows()
        .filter((row) => !(row.tableId === context.table.id && row.targetType === 'card' && row.targetId === card.id)),
    );
    cardTableStore.replaceLinks(
      cardTableStore.getLinks().filter((link) => link.parentInstanceId !== card.id && link.childInstanceId !== card.id),
    );
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async convertToken(request: CardTableTokenConvertRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.table.id, request.cardId);
    const zone = zoneOfId(context.table.id, card.zoneId);
    const zoneContext = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, zoneContext.manifestZone, zone, context.seat)) throw denied('cardId');
    if (!card.isToken) throw invalid('cardId', 'Превратить можно только фишку');
    if (card.definitionId === null) throw invalid('cardId', 'У фишки нет определения');
    card.isToken = false;
    card.sourceInstanceId = null;
    cardTableStore.replaceOverrideRows(
      cardTableStore
        .getOverrideRows()
        .filter((row) => !(row.instanceId === card.id && row.field === CARD_TABLE_LIMITS.destroyMarkerField)),
    );
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },
};
