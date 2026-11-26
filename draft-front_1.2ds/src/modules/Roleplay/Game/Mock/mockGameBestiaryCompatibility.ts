import type { BestiaryPackCompatibility } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibility';
import type { BestiaryPackCompatibilityCreature } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibilityCreature';

const delay = (ms = 120) => new Promise((resolve) => setTimeout(resolve, ms));

/** Строка отчёта для одного существа. */
function creature(id: number, status: BestiaryPackCompatibilityCreature['status']): BestiaryPackCompatibilityCreature {
  return {
    creatureId: id,
    creatureName: `Существо #${id}`,
    status,
    changes: status === 'unchanged' ? [] : ['Способность «Удар»: было → отсутствует в ревизии игры'],
    problems: status === 'conflicted' ? ['Ревизия игры не содержит расу существа'] : [],
    warning: null,
  };
}

/** Мок отчёта совместимости с тремя сценариями по номеру вариации. */
export async function checkBestiaryPackCompatibility(
  _gameId: number,
  variationId: number,
  creatureIds?: number[],
  _signal?: AbortSignal,
): Promise<BestiaryPackCompatibility> {
  await delay();
  const scenario = variationId % 3;
  const ids = (creatureIds ?? [21, 22]).slice(0, 2);
  const items = ids.map((id, index) =>
    creature(id, scenario === 0 ? 'unchanged' : scenario === 1 && index === 0 ? 'changed' : 'conflicted'),
  );
  const variationRevision = scenario === 0 ? 2 : 1;
  const matchPercent = scenario === 0 ? 100 : scenario === 1 ? 67 : 50;

  return {
    gameSpaceId: 3,
    gameSpaceCode: 'SRD',
    gameRevision: 2,
    variationSpaceId: 3,
    variationSpaceCode: 'SRD',
    variationRevision,
    matchPercent,
    sourceCount: 3,
    targetCount: scenario === 0 ? 3 : 2,
    commonCount: scenario === 0 ? 3 : 2,
    changedCodes: scenario === 0 ? [] : ['swing'],
    addedCodes: scenario === 2 ? ['ap'] : [],
    removedCodes: scenario === 2 ? ['hp'] : [],
    ruleItems:
      scenario === 0
        ? []
        : [
            {
              code: 'swing',
              name: 'Удар',
              status: 'changed',
              sourceName: 'Удар',
              targetName: 'Мощный удар',
            },
          ],
    total: ids.length,
    unchanged: items.filter((item) => item.status === 'unchanged').length,
    changed: items.filter((item) => item.status === 'changed').length,
    conflicted: items.filter((item) => item.status === 'conflicted').length,
    items,
    truncated: ids.length > 2,
  };
}
