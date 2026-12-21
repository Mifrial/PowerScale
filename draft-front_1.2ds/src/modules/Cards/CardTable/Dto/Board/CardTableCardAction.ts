import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';

export interface CardTableCardAction {
  id: CardTableCardActionId;
  label: string;
  children?: CardTableCardAction[];
}
