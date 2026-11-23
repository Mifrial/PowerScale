<script setup lang="ts">
import { computed, ref } from 'vue';
import { useCharacterDraftStore } from '@/modules/Roleplay/Character/Store/characterDraft';
import { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
import LightChip from '@/modules/Core/UI/Component/light/LightChip.vue';
import EditorAbilityRow from '@/modules/Roleplay/Character/Component/Editor/EditorAbilityRow.vue';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterEditorModel } from '@/modules/Roleplay/Character/Dto/Editor/CharacterEditorModel';
import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';
import type { EditorAbilityZone } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityZone';
import type { EditorExtraBudget } from '@/modules/Roleplay/Character/Dto/Editor/EditorExtraBudget';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const props = defineProps<{
  build: CharacterBuild;
  model: CharacterEditorModel;
  draftKey: string | null;
  keywords: Keyword[];
  rules: Rule[];
}>();

const draftStore = useCharacterDraftStore();
/** Раскрытые строки переживают ремаунты (как в BaseTab). */
const openSet = ref<Set<string>>(new Set());

const extraEntries = computed<[string, EditorExtraBudget][]>(() => {
  const extra = props.model.budgets.extra;

  return extra ? Object.entries(extra) : [];
});

function budgetLabel(budget: EditorExtraBudget): string {
  return budget.total === null ? String(budget.spent) : `${budget.spent} / ${budget.total}`;
}

function abilitiesOf(budget: EditorExtraBudget): EditorAbility[] {
  const access = new Set(budget.access);

  return props.model.abilities
    .filter((ability) => access.has(ability.ruleCode))
    .map((ability) => ({
      ...ability,
      parameters: ability.parameters.map((parameter) => ({
        ...parameter,
        max: parameter.unrestrictedMax,
        cappedByRace: false,
      })),
    }));
}

function rowKey(zoneCode: string, ability: EditorAbility): string {
  return `${zoneCode}:${ability.ruleCode}`;
}

function setOpen(key: string, open: boolean): void {
  if (open) openSet.value.add(key);
  else openSet.value.delete(key);
}

function zoneOf(ability: EditorAbility, zoneCode: string): EditorAbilityZone | null {
  return ability.zones.find((zone) => zone.zoneCode === zoneCode) ?? null;
}

// Покупка всегда списывается в базовую зону карты: синтетическая зона бюджета — только для цены строки.
function baseZoneOf(ability: EditorAbility): string {
  const extraCodes = new Set(extraEntries.value.map(([code]) => code));
  const base = ability.zones.find((zone) => zone.kind !== 'automatic' && !extraCodes.has(zone.zoneCode));

  return base?.zoneCode ?? 'os';
}

function fullShares(
  baseZone: string,
  zoneCode: string,
  budget: EditorExtraBudget,
): { zoneCode: string; ruleCode?: string }[] {
  const sourceCode = budget.sources[0];

  return sourceCode ? [{ zoneCode: baseZone }, { zoneCode, ruleCode: sourceCode }] : [{ zoneCode: baseZone }];
}

function setLevel(zoneCode: string, budget: EditorExtraBudget, ability: EditorAbility, level: number): void {
  const baseZone = baseZoneOf(ability);
  const costShares = level > 0 ? fullShares(baseZone, zoneCode, budget) : [];
  const next = characterBuildService.setAbilityLevel(props.build, ability.ruleCode, level, props.rules, {
    zone: baseZone,
    costShares,
  });
  draftStore.patchBuild(props.draftKey, { abilities: next.abilities });
}

function setParameter(
  zoneCode: string,
  budget: EditorExtraBudget,
  ability: EditorAbility,
  code: string,
  value: number | { base: number; size: number },
): void {
  const baseZone = baseZoneOf(ability);
  const chosen = typeof value === 'number' ? value : value.base;
  const costShares = chosen > 0 ? fullShares(baseZone, zoneCode, budget) : [];
  const next = characterBuildService.setAbilityParameter(props.build, ability.ruleCode, code, value, props.rules, {
    zone: baseZone,
    costShares,
  });
  draftStore.patchBuild(props.draftKey, { abilities: next.abilities });
}

function stepPriceOf(zoneCode: string, ability: EditorAbility): number {
  const param = ability.parameters[0];
  if (param) return param.extensionUnitCost ?? param.perUnit;

  return zoneOf(ability, zoneCode)?.levelCosts[ability.level] ?? 0;
}

function stepUpDisabledReason(zoneCode: string, budget: EditorExtraBudget, ability: EditorAbility): string | undefined {
  if (budget.total !== null) {
    const shortage = budget.spent + stepPriceOf(zoneCode, ability) - budget.total;
    if (shortage > 0) return `Не хватает ${shortage} ${budget.label}`;
  }

  return undefined;
}
</script>

<template>
  <div>
    <div v-if="!extraEntries.length" class="text-caption text-medium-emphasis pa-4">
      Дополнительные бюджеты недоступны.
    </div>
    <section v-for="[zoneCode, budget] in extraEntries" :key="zoneCode" class="mb-6">
      <div class="d-flex align-center ga-2 mb-2 flex-wrap">
        <span class="text-subtitle-1 font-weight-medium">{{ budget.label }}</span>
        <LightChip :color="budget.exceeded ? 'warning' : undefined" variant="tonal">
          {{ budgetLabel(budget) }}
        </LightChip>
      </div>
      <v-alert v-if="budget.exceeded" type="warning" variant="tonal" density="compact" class="mb-2">
        Бюджет «{{ budget.label }}» превышен
      </v-alert>
      <EditorAbilityRow
        v-for="ability in abilitiesOf(budget)"
        :key="ability.ruleCode"
        :ability="ability"
        :keywords="props.keywords"
        :rules="props.rules"
        :zone-code="zoneCode"
        :zone-label="budget.label"
        :open="openSet.has(rowKey(zoneCode, ability))"
        :unit-cost="ability.parameters[0]?.extensionUnitCost"
        :step-up-disabled-reason="stepUpDisabledReason(zoneCode, budget, ability)"
        @update:open="setOpen(rowKey(zoneCode, ability), $event)"
        @set-level="(_ruleCode, level) => setLevel(zoneCode, budget, ability, level)"
        @set-parameter="(_ruleCode, code, value) => setParameter(zoneCode, budget, ability, code, value)"
      />
      <div v-if="!abilitiesOf(budget).length" class="text-caption text-medium-emphasis">
        Нет доступных способностей.
      </div>
    </section>
  </div>
</template>
