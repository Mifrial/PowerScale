import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { CardLayoutBlock } from '@/modules/Cards/Card/Enum/CardLayoutBlock';

export const CARD_BLOCK_FIELD_TYPES: Record<CardLayoutBlock, CardFieldType[]> = {
  header: ['text', 'number', 'tags', 'bool', 'html'],
  art: ['image'],
  stats: ['number', 'text', 'bool'],
  tags: ['tags', 'bool'],
  body: ['text', 'html'],
  footer: ['text', 'number', 'tags', 'bool', 'html'],
};
