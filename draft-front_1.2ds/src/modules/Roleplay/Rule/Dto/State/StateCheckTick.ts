import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик `state_check` состояния. */
export type StateCheckTick = Extract<StateTickEffect, { type: 'state_check' }>;
