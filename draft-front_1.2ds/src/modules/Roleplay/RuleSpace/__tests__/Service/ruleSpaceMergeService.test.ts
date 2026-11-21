import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpaceMergeSlice } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeContext';
import { RuleSpaceMergeService } from '@/modules/Roleplay/RuleSpace/Service/RuleSpaceMergeService';

const service = new RuleSpaceMergeService();

function rule(code: string, name: string, spaceId = 2): Rule {
  return {
    id: 1,
    code,
    type: 'ability',
    name,
    description: '',
    spaceId,
    createdAt: 1,
    mechanics: [],
    active: true,
  };
}

function slice(rules: Rule[], revision = 1): RuleSpaceMergeSlice {
  return { revision, rules, sections: [] };
}

describe('RuleSpaceMergeService', () => {
  it('accepts additions and changes from source, keeps local rules', () => {
    const base = slice([rule('human', 'Human')]);
    const source = slice([rule('human', 'Human'), rule('orc', 'Orc')], 2);
    const target = slice([rule('human', 'Human'), rule('elf', 'Elf')]);

    const preview = service.prepare(base, source, target);
    expect(preview.added.map((item) => item.code)).toEqual(['orc']);
    expect(preview.changed).toEqual([]);
    expect(preview.conflicts).toEqual([]);
    expect(preview.candidateRules.map((item) => item.code).sort()).toEqual(['elf', 'human', 'orc']);
  });

  it('applies a source change when the game did not touch the rule', () => {
    const base = slice([rule('human', 'Human')]);
    const source = slice([rule('human', 'Human 2')], 2);
    const target = slice([rule('human', 'Human')]);

    const preview = service.prepare(base, source, target);
    expect(preview.changed.map((item) => item.name)).toEqual(['Human 2']);
    expect(preview.conflicts).toEqual([]);
    expect(preview.candidateRules[0].name).toBe('Human 2');
  });

  it('keeps a game-only edit without a false conflict', () => {
    const base = slice([rule('agility', 'Ловкость'), rule('endurance', 'Стойкость')]);
    const source = slice([rule('agility', 'Ловкость+'), rule('endurance', 'Стойкость')], 2);
    const target = slice([rule('agility', 'Ловкость'), rule('endurance', 'Стойкость+')]);

    const preview = service.prepare(base, source, target);
    expect(preview.changed.map((item) => item.code)).toEqual(['agility']);
    expect(preview.conflicts).toEqual([]);
    expect(preview.candidateRules.find((item) => item.code === 'endurance')?.name).toBe('Стойкость+');
    expect(preview.candidateRules.find((item) => item.code === 'agility')?.name).toBe('Ловкость+');
  });

  it('conflicts on two-sided edits and resolves by choice', () => {
    const base = slice([rule('human', 'Human')]);
    const source = slice([rule('human', 'Human S')], 2);
    const target = slice([rule('human', 'Human G')]);

    const preview = service.prepare(base, source, target);
    expect(preview.conflicts).toHaveLength(1);
    expect(preview.conflicts[0].kind).toBe('changed_both');
    expect(preview.candidateRules[0].name).toBe('Human G');
    expect(service.withChoices(preview, { human: 'source' }).rules[0].name).toBe('Human S');
  });

  it('treats placement-only differences as equal bodies', () => {
    const base = slice([{ ...rule('human', 'Human'), catalogSection: 'body', catalogSortOrder: 1 }]);
    const source = slice([{ ...rule('human', 'Human'), catalogSection: 'combat', catalogSortOrder: 5 }], 2);
    const target = slice([{ ...rule('human', 'Human'), catalogSection: 'body', catalogSortOrder: 1 }]);

    const preview = service.prepare(base, source, target);
    expect(preview.conflicts).toEqual([]);
    expect(preview.changed).toEqual([]);
  });

  it('publishes a removal from source and keeps a game removal', () => {
    const base = slice([rule('human', 'Human'), rule('orc', 'Orc')]);
    const source = slice([rule('human', 'Human')], 2);
    const target = slice([rule('human', 'Human'), rule('orc', 'Orc')]);

    const preview = service.prepare(base, source, target);
    expect(preview.removedCodes).toEqual(['orc']);
    expect(preview.candidateRules.map((item) => item.code)).toEqual(['human']);

    const gameRemoved = service.prepare(base, source, slice([rule('human', 'Human')]));
    expect(gameRemoved.removedCodes).toEqual([]);
    expect(gameRemoved.conflicts).toEqual([]);
  });

  it('does not produce a false conflict when the base was advanced', () => {
    const base = slice([rule('human', 'Human')], 2);
    const source = slice([rule('human', 'Human 2')], 3);
    const target = slice([rule('human', 'Human 2')]);

    const preview = service.prepare(base, source, target);
    expect(preview.conflicts).toEqual([]);
    expect(preview.changed).toEqual([]);
  });

  it('conflicts when source changes a rule the game removed', () => {
    const base = slice([rule('human', 'Human')]);
    const source = slice([rule('human', 'Human 2')], 2);
    const target = slice([{ ...rule('human', 'Human'), active: false }]);

    const preview = service.prepare(base, source, target);
    expect(preview.conflicts).toHaveLength(1);
    expect(preview.conflicts[0].kind).toBe('changed_removed');
    expect(service.withChoices(preview, { human: 'source' }).rules.map((item) => item.code)).toEqual(['human']);
  });
});
