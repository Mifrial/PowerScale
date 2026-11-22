import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Плоский HTTP-контракт bestiary.findPage. */
export interface BestiaryQuery {
  scope: BestiaryScope;
  gameId?: number;
  query?: string;
  cursor?: number;
  limit?: number;
  /** Точные коды тегов (AND). */
  tags?: string[];
}
