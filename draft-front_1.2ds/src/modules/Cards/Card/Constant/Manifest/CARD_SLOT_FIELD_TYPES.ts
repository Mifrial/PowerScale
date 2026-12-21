import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';

export const CARD_SLOT_FIELD_TYPES: Record<CardLayoutSlot, CardFieldType[]> = {
  headerRight: ['text', 'number', 'tags', 'bool', 'html'],
  art: ['image'],
  typeLine: ['text', 'number', 'tags', 'bool'],
  body: ['text', 'html', 'tokens'],
  corner: ['number', 'text', 'bool'],
  footer: ['text', 'number', 'tags', 'bool', 'html'],
};
