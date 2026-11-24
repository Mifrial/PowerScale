import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик `state_raise` состояния. */
export type StateRaiseTick = Extract<StateTickEffect, { type: 'state_raise' }>;
