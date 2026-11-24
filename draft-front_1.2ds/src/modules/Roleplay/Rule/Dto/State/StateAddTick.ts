import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик `state_add` состояния. */
export type StateAddTick = Extract<StateTickEffect, { type: 'state_add' }>;
