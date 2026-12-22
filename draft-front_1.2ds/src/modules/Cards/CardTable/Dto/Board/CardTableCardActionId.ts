/**
 * Идентификаторы действий меню карты.
 *
 * `token:<definitionId>` открывает создание фишки из спеки карты,
 * `unlink:<linkId>` разрывает конкретную связь карты.
 */
export type CardTableCardActionId =
  | 'preview'
  | 'move'
  | 'rotate'
  | 'flip'
  | 'playFaceDown'
  | 'transfer'
  | 'pushToStack'
  | 'popFromStack'
  | 'stackToGraveyard'
  | 'toGraveyard'
  | 'toExile'
  | 'toHand'
  | 'counters'
  | 'overrides'
  | 'links'
  | 'copyToken'
  | 'convertToken'
  | 'deleteToken'
  | 'arrow'
  | 'other'
  | `token:${number}`
  | `unlink:${number}`;

/**
 * Действие создания фишки из спеки карты.
 *
 * @param id Идентификатор.
 */
export function isSpecTokenActionId(id: CardTableCardActionId): id is `token:${number}` {
  return id.startsWith('token:');
}

/**
 * Определение фишки из идентификатора действия.
 *
 * @param id Идентификатор вида `token:<definitionId>`.
 */
export function getSpecTokenDefinitionId(id: `token:${number}`): number {
  return Number(id.slice('token:'.length));
}

/**
 * Действие разрыва конкретной связи карты.
 *
 * @param id Идентификатор.
 */
export function isUnlinkActionId(id: CardTableCardActionId): id is `unlink:${number}` {
  return id.startsWith('unlink:');
}

/**
 * Связь из идентификатора действия.
 *
 * @param id Идентификатор вида `unlink:<linkId>`.
 */
export function getUnlinkLinkId(id: `unlink:${number}`): number {
  return Number(id.slice('unlink:'.length));
}
