import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик `state_value_step` состояния. */
export type StateValueStepTick = Extract<StateTickEffect, { type: 'state_value_step' }>;
