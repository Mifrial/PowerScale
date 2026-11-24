import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CheckSpec } from '@/modules/Roleplay/Rule/Dto/Check/CheckSpec';
import { exhaustionCheckService } from '@/modules/Roleplay/Game/Service/Instance/exhaustionCheckService';

function stateRule(code: string): Rule {
  return {
    code,
    type: 'state',
    spec: { value_type: 'flag', aggregation: 'max', effects: [] },
  } as unknown as Rule;
}

function checkSpec(outcomes: CheckSpec['outcomes']): CheckSpec {
  return {
    type: 'check',
    difficulty_input: { kind: 'none' },
    allowed_modes: 'solo',
    outcomes,
  };
}

describe('ExhaustionCheckService.outcomeForRating', () => {
  const rules = [stateRule('tired'), stateRule('spent'), stateRule('asleep')];

  it('берёт вид упадка из роли исхода, а код — из исхода', () => {
    const check = checkSpec([
      { rating: -1, state_rule_code: 'tired', role: 'weakness' },
      { rating: -2, state_rule_code: 'spent', role: 'disabled' },
      { max_rating: -3, state_rule_code: 'asleep', role: 'unconscious' },
    ]);

    expect(exhaustionCheckService.outcomeForRating(check, rules, -1)).toEqual({
      outcome: 'weakness',
      code: 'tired',
    });
    expect(exhaustionCheckService.outcomeForRating(check, rules, -2)).toEqual({
      outcome: 'disabled',
      code: 'spent',
    });
    expect(exhaustionCheckService.outcomeForRating(check, rules, -3)).toEqual({
      outcome: 'unconscious',
      code: 'asleep',
    });
    expect(exhaustionCheckService.outcomeForRating(check, rules, -8)).toEqual({
      outcome: 'unconscious',
      code: 'asleep',
    });
  });

  it('не накладывает состояние, если исход не совпал или задан чистым', () => {
    const check = checkSpec([
      { rating: -1, state_rule_code: 'tired', role: 'weakness' },
      { max_rating: -5, state_rule_code: null },
    ]);

    expect(exhaustionCheckService.outcomeForRating(check, rules, 0)).toEqual({ outcome: 'clear', code: null });
    expect(exhaustionCheckService.outcomeForRating(check, rules, -2)).toEqual({ outcome: 'clear', code: null });
    expect(exhaustionCheckService.outcomeForRating(check, rules, -6)).toEqual({ outcome: 'clear', code: null });
  });

  it('без карточки проверки исход чистый', () => {
    expect(exhaustionCheckService.outcomeForRating(null, rules, -1)).toEqual({ outcome: 'clear', code: null });
  });
});

describe('ExhaustionCheckService.declineCodes', () => {
  it('снимает только коды исходов с ролью', () => {
    const check = checkSpec([
      { rating: -1, state_rule_code: 'tired', role: 'weakness' },
      { rating: -2, state_rule_code: 'spent', role: 'disabled' },
      { max_rating: -3, state_rule_code: 'tired', role: 'weakness' },
      { max_rating: -4, state_rule_code: 'lying' },
    ]);

    expect(exhaustionCheckService.declineCodes([], check)).toEqual(['tired', 'spent']);
  });
});
