import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';

/** Поля оружия, общие для всех строк широкого удара. */
export interface WideStrikeFields {
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  instanceIndex?: number;
  ammunitionInventoryId?: number;
  /** Коды объявленных модификаторов действия. */
  modifiers?: string[];
}

/**
 * Строки `context.strikes` широкого удара.
 *
 * Условия и признак ручной дистанции живут на строке удара, а `target` — только
 * пара `{type, id}`: серверный разбор отвергает лишние ключи в цели.
 */
export function wideStrikeRows(
  targets: (GamePhpParticipant & { conditions?: Record<string, unknown>; distanceOverride?: boolean })[],
  fields: WideStrikeFields,
) {
  return targets.map(({ conditions, distanceOverride, ...target }) => ({
    itemInventoryId: fields.itemInventoryId,
    itemRuleCode: fields.itemRuleCode,
    profileType: fields.profileType,
    profileIndex: fields.profileIndex,
    instanceIndex: fields.instanceIndex ?? 0,
    ...(fields.ammunitionInventoryId !== undefined ? { ammunitionInventoryId: fields.ammunitionInventoryId } : {}),
    ...(fields.modifiers?.length ? { modifiers: [...fields.modifiers] } : {}),
    ...(conditions !== undefined ? { conditions } : {}),
    ...(distanceOverride === true ? { distanceOverride: true } : {}),
    target,
  }));
}
