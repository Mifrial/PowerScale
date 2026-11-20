import type { NpcMassTranslateSkip } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateSkip';

/** Итог одного батча массового перевода НПС (и накопленный прогресс попапа). */
export interface NpcMassTranslateBatch {
  processed: number;
  translated: number;
  unchanged: number;
  changed: number;
  total: number;
  nextCursorNpcId: number;
  done: boolean;
  skipped: NpcMassTranslateSkip[];
}
