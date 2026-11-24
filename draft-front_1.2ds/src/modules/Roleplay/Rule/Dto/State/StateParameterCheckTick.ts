import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';

/** Тик `parameter_check` состояния. */
export type StateParameterCheckTick = Extract<StateTickEffect, { type: 'parameter_check' }>;
