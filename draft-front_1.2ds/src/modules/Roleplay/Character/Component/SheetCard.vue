<script setup lang="ts">
import { useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { computed, onMounted, ref, watch } from 'vue';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { SHEET_SECTION_LABELS } from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_SECTIONS';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { SheetSection } from '@/modules/Roleplay/Character/Enum/SheetSection';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { characterOverviewService } from '@/modules/Roleplay/Character/Service/Instance/characterOverviewService';
import { characterHttpViewService } from '@/modules/Roleplay/Character/Service/Instance/characterHttpViewService';
import { grantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';

/**
 * Просмотр листа в контексте игры по видимым секциям (общий для персонажей-в-игре и НПС).
 * `visibleSections` вычисляет вызывающий через `visibleSheetSections` (зоны + роли).
 * Имена правил резолвятся из ревизии (`spaceId`/`rulesRevision`).
 */
const props = withDefaults(
  defineProps<{
    name: string;
    version: CharacterVersion | null;
    visibleSections: SheetSection[];
    spaceId: number | null;
    rulesRevision: number | null;
    /** Описания вне листа (НПС без version); приоритет — у version. */
    shortDescription?: string | null;
    fullDescription?: string | null;
  }>(),
  {
    shortDescription: null,
    fullDescription: null,
  },
);

const { keywords, fetchTags } = useKeywords();
const spaceRevision = useSpaceRevision();
const { signal } = useAbortable();
const rules = ref<Rule[]>([]);

onMounted(() => {
  void fetchTags();
});

const rulesByCode = computed(() => new Map(rules.value.map((rule) => [rule.code, rule])));

const displayVersion = computed(() => {
  if (!props.version) return null;
  if (rules.value.length === 0) return props.version;

  return characterHttpViewService.materializeKeepingRuntime(
    props.version,
    props.spaceId ?? 0,
    rules.value,
    keywords.value,
  );
});

const sheetSummary = computed(() => {
  const version = displayVersion.value;
  if (!version || rules.value.length === 0) {
    return { characteristics: [], abilities: [], resources: [] };
  }

  return characterOverviewService.sheetSummary(version, rules.value);
});

const sheetAbilities = computed(() => sheetSummary.value.abilities);
const sheetCharacteristics = computed(() => sheetSummary.value.characteristics);
const sheetResources = computed(() => sheetSummary.value.resources);
const visibleInventory = computed(() =>
  (displayVersion.value?.inventory ?? []).filter((item) => {
    const rule = item.ruleCode ? rulesByCode.value.get(item.ruleCode) : undefined;
    const spec = rule?.spec as ItemSpec | undefined;
    if (spec?.inventory_visible !== false) return true;
    if ((displayVersion.value?.items ?? []).some((row) => row.inventoryId === item.id)) return true;
    if ((item.modifierRuleCodes?.length ?? 0) > 0) return true;
    if (!item.ruleCode || !displayVersion.value) return false;

    return (
      grantedItemService.modifierCodes(
        { abilities: displayVersion.value.abilities, raceRuleCode: displayVersion.value.raceRuleCode },
        item.ruleCode,
        rules.value,
      ).length > 0
    );
  }),
);
/** Источники-хранилища: у кристалла нет характеристики, но есть Предельная мощь и мана. */
const magicSources = computed(() => (displayVersion.value?.items ?? []).filter((source) => source.isSource !== false));
/** Чистые накопители маны: без мощи и каста. */
const manaStorages = computed(() => (displayVersion.value?.items ?? []).filter((source) => source.isSource === false));

function ruleName(ruleCode: string | null): string | null {
  if (!ruleCode) return null;

  return rulesByCode.value.get(ruleCode)?.name ?? ruleCode;
}

/** Имя предмета: правило или кастомный «предмет мастера» (ruleCode null → name). */
function itemName(item: { ruleCode: string | null; name?: string | null }): string {
  if (item.ruleCode === null) return item.name ?? 'Предмет мастера';

  return ruleName(item.ruleCode) ?? item.ruleCode;
}

function powerLabel(value: { base: number; size: number }): string {
  return DimensionalNumber.from(value).toString();
}

function sectionVisible(section: SheetSection): boolean {
  return props.visibleSections.includes(section);
}

watch(
  () => [props.spaceId, props.rulesRevision, props.version] as const,
  ([spaceId, revision, version]) => {
    if (spaceId === null || revision === null || !version) {
      rules.value = [];

      return;
    }
    void spaceRevision
      .fetchRevision(spaceId, revision, signal.value)
      .then((revisionResult) => {
        rules.value = revisionResult.rules;
      })
      .catch(() => {
        rules.value = [];
      });
  },
  { immediate: true },
);
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <h3 class="text-h6">{{ name }}</h3>

    <div v-if="sectionVisible('shortDescription')" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.shortDescription }}</div>
      <div class="text-body-2">{{ displayVersion?.shortDescription ?? props.shortDescription }}</div>
    </div>
    <div v-if="sectionVisible('fullDescription')" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.fullDescription }}</div>
      <div class="text-body-2">{{ displayVersion?.fullDescription ?? props.fullDescription }}</div>
    </div>

    <div v-if="sectionVisible('race') && displayVersion?.raceRuleCode" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.race }}</div>
      <div class="text-body-2">{{ ruleName(displayVersion.raceRuleCode) }}</div>
    </div>

    <div v-if="sectionVisible('characteristics') && sheetCharacteristics.length" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.characteristics }}</div>
      <div class="d-flex flex-column">
        <div v-for="characteristic in sheetCharacteristics" :key="characteristic.ruleCode" class="sheet-row">
          <span class="text-body-2">{{ characteristic.name }}</span>
          <v-spacer />
          <span class="text-body-2">{{ characteristic.valueLabel }}</span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('characteristics') && magicSources.length" class="sheet-block">
      <div class="sheet-label">Магические источники</div>
      <div class="d-flex flex-column">
        <div v-for="source in magicSources" :key="source.inventoryId" class="sheet-row">
          <span class="text-body-2">{{ itemName({ ruleCode: source.ruleCode }) }}</span>
          <v-spacer />
          <span class="text-body-2">
            мощь {{ powerLabel(source.maxPower) }} · мана {{ source.mana }}/{{ source.manaMax }}
          </span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('characteristics') && manaStorages.length" class="sheet-block">
      <div class="sheet-label">Накопители маны</div>
      <div class="d-flex flex-column">
        <div v-for="source in manaStorages" :key="`mana_${source.inventoryId}`" class="sheet-row">
          <span class="text-body-2">{{ itemName({ ruleCode: source.ruleCode }) }}</span>
          <v-spacer />
          <span class="text-body-2">мана {{ source.mana }}/{{ source.manaMax }}</span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('resources') && sheetResources.length" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.resources }}</div>
      <div class="d-flex flex-column">
        <div v-for="resource in sheetResources" :key="resource.ruleCode" class="sheet-row">
          <span class="text-body-2">{{ resource.name }}</span>
          <v-spacer />
          <span class="text-body-2">{{ resource.currentLabel }} / {{ resource.maxLabel }}</span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('abilities') && sheetAbilities.length" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.abilities }}</div>
      <div class="d-flex flex-column">
        <div v-for="ability in sheetAbilities" :key="ability.instanceKey" class="sheet-row">
          <span class="text-body-2">
            {{ ability.name }}
            <template v-if="ability.domainLabel"> · {{ ability.domainLabel }}</template>
          </span>
          <v-spacer />
          <span class="text-body-2">{{ ability.level > 0 ? `уровень ${ability.level}` : '' }}</span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('inventory') && visibleInventory.length" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.inventory }}</div>
      <div class="d-flex flex-column">
        <div v-for="item in visibleInventory" :key="item.id" class="sheet-row">
          <span class="text-body-2">{{ itemName(item) }}</span>
          <v-spacer />
          <span class="text-body-2">×{{ item.quantity }}</span>
        </div>
      </div>
    </div>

    <div v-if="sectionVisible('states') && displayVersion?.states.length" class="sheet-block">
      <div class="sheet-label">{{ SHEET_SECTION_LABELS.states }}</div>
      <div class="d-flex ga-1 flex-wrap">
        <v-chip v-for="state in displayVersion.states" :key="state.stateRuleCode" size="x-small" variant="tonal">
          {{ ruleName(state.stateRuleCode) }}
        </v-chip>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sheet-block {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.sheet-label {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface-variant));
}
.sheet-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>
