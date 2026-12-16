/** Публичный payload вложения журнала: id стола и только публичной карты. */
export interface CardTableChatAttachment {
  tableId: number;
  cardId?: number;
}
