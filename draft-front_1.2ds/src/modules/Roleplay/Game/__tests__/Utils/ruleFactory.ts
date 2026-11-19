import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Минимальная валидная Rule для юнит-тестов: обязательные поля заполнены заглушками. */
export function makeRule(partial: Partial<Rule> & Pick<Rule, 'code' | 'type'>): Rule {
  return {
    id: 1,
    name: partial.code,
    description: '',
    spaceId: 1,
    mechanics: [],
    createdAt: 0,
    ...partial,
  };
}
