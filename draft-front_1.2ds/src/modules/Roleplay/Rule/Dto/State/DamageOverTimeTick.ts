import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик периодического урона состояния. */
export type DamageOverTimeTick = Extract<StateTickEffect, { type: 'damage_over_time' }>;
