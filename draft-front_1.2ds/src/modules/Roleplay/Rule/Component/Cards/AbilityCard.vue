<script setup lang="ts">
import { computed } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { AbilitySpecDraft } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecDraft';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { AbilityType } from '@/modules/Roleplay/Rule/Enum/Ability/AbilityType';
import type { ActionComponent } from '@/modules/Roleplay/Rule/Dto/Ability/ActionComponent';
import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import type { SpellValue } from '@/modules/Roleplay/Rule/Dto/Ability/SpellValue';
import { abilityTypeChipLabelService } from '@/modules/Roleplay/Rule/Service/Instance/abilityTypeChipLabelService';
import { abilitySpecService } from '@/modules/Roleplay/Rule/Service/Instance/abilitySpecService';
import { ruleViewLabelService } from '@/modules/Roleplay/Rule/Service/Instance/ruleViewLabelService';
import { spellUpgradeNormalizer } from '@/modules/Roleplay/Rule/Service/Spec/SpellUpgradeNormalizer';
import { resourceShortName } from '@/modules/Roleplay/Rule/Utils/resourceShortName';
import { actionEffectLabelService } from '@/modules/Roleplay/Rule/Service/Instance/actionEffectLabelService';
import { HIT_RESOLUTION_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Ability/HIT_RESOLUTION_OPTIONS';
import { SPELL_DURATION_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Ability/SPELL_DURATION_OPTIONS';
import { spellDurationLabelService } from '@/modules/Roleplay/Rule/Service/Instance/spellDurationLabelService';
import { spellDamageService } from '@/modules/Roleplay/Rule/Service/Instance/spellDamageService';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { KNOWLEDGE_FIELDS } from '@/modules/Roleplay/Rule/Constant/Knowledge/KNOWLEDGE_FIELDS';

const props = defineProps<{
  rule: Rule;
  rules: Rule[];
  keywords: Keyword[];
}>();

const spec = computed<AbilitySpecDraft | null>(() => (props.rule.spec as AbilitySpecDraft) ?? null);

const ruleTagCodes = computed(() => {
  const ids = props.rule.keywordIds ?? [];

  return props.keywords.filter((t) => ids.includes(t.id)).map((t) => t.code);
});

const type = computed<AbilityType | null>(() => {
  const s = spec.value;
  if (s?.type) return s.type;

  return abilitySpecService.resolveTypeFromKeywords(ruleTagCodes.value);
});

const typeChipLabel = computed(() =>
  abilityTypeChipLabelService.label(type.value, props.keywords, props.rule.keywordIds ?? [], props.rules),
);

const groupInfo = computed(() => {
  const s = spec.value;
  if (s?.type !== 'group') return null;

  return {
    selectLimit: s.selectLimit ?? -1,
    members: props.rules.filter(
      (r) =>
        r.type === 'ability' && (r.spec as { group_code?: string | null } | undefined)?.group_code === props.rule.code,
    ),
  };
});

const actionComponents = computed(() => spec.value?.action_components ?? []);
const processExitCodes = computed(() => new Set(spec.value?.process?.exit_step_codes ?? []));
const processLadderSteps = computed(
  () => spec.value?.process?.steps.filter((step) => !processExitCodes.value.has(step.code)) ?? [],
);
const processExitSteps = computed(
  () => spec.value?.process?.steps.filter((step) => processExitCodes.value.has(step.code)) ?? [],
);
const resourceComponents = computed(() => actionComponents.value.filter((c) => c.type === 'resource'));
const nonResourceComponents = computed(() => actionComponents.value.filter((c) => c.type !== 'resource'));
const actionEffects = computed(() => spec.value?.action_effects ?? []);

const sortedRequirements = computed(() => [...(spec.value?.requirements ?? [])].sort((a, b) => a.level - b.level));

const sortedGrants = computed(() => [...(spec.value?.grants ?? [])].sort((a, b) => a.level - b.level));

const pointNames = computed(() => {
  const map = new Map<string, string>();
  for (const r of props.rules) {
    if (r.type === 'points') map.set(r.code, r.name);
  }

  return map;
});

function zoneLabel(zone: string): string {
  return pointNames.value.get(zone) ?? zone;
}

function resourceName(code: string): string {
  const r = props.rules.find((rr) => rr.code === code && rr.type === 'resource');

  return r?.name ?? code;
}

function abilityName(code: string): string {
  const r = props.rules.find((rr) => rr.code === code && rr.type === 'ability');

  return r?.name ?? code;
}

function formatAmount(amount: unknown): string {
  return ruleViewLabelService.amount(amount, props.rules);
}

function formatStepCost(cost: { resource_code: string; amount: unknown }): string {
  if (cost.amount && typeof cost.amount === 'object' && 'type' in cost.amount && cost.amount.type === 'turn') {
    return formatAmount(cost.amount);
  }
  const short = resourceShortName(cost.resource_code);

  return short
    ? `${formatAmount(cost.amount)} ${short}`
    : `${resourceName(cost.resource_code)}: ${formatAmount(cost.amount)}`;
}

const durationLabel = computed(() => {
  const d = spec.value?.spell?.duration;
  if (!d) return '—';
  if (d.type === 'sustained') return spellDurationLabelService.action(d);
  const typeLabel = SPELL_DURATION_OPTIONS.find((option) => option.value === d.type)?.title ?? d.type;
  if (d.type === 'instant') return typeLabel;
  const parts = [typeLabel];
  if (d.type === 'refreshable' && d.action_cost !== undefined) parts.push(`${formatAmount(d.action_cost)} ОД`);
  if ('limit' in d && d.limit) parts.push(`предел ${formatAmount(d.limit.value)} ${limitUnitLabel(d.limit.unit)}`);

  return parts.join(', ');
});

const hitResolutionLabel = computed(() => {
  const resolution = spec.value?.hit_resolution;
  if (!resolution) return null;
  const typeLabel = HIT_RESOLUTION_OPTIONS.find((option) => option.value === resolution.type)?.title ?? resolution.type;
  if (resolution.type === 'auto') return `${typeLabel} (${resolution.rating} РУ)`;

  return typeLabel;
});

const spellDamageText = computed(() => {
  const damage = spec.value?.spell?.damage;
  if (!damage) return null;
  const typeName = props.rules.find((rule) => rule.code === damage.damage_type_code)?.name ?? damage.damage_type_code;

  return spellDamageService.describe(damage, typeName);
});

const spellUpgrade = computed(() =>
  spec.value?.spell_upgrade
    ? spellUpgradeNormalizer.normalize(spec.value.spell_upgrade, spec.value.parent_ability_code ?? null)
    : null,
);

const spellUpgradeChainLabel = computed(() => {
  const chain = spellUpgrade.value?.effects.find((effect) => effect.type === 'chain');
  if (chain?.type !== 'chain') return null;

  return `цепь: −${chain.damage_size_per_hop} размер за прыжок, порог ${ruleViewLabelService.dimensional(chain.min)}, дистанция от последнего попадания, ту же цель только через другую`;
});

const spellUpgradeCastLabel = computed(() => {
  const upgrade = spellUpgrade.value;
  if (!upgrade) return null;
  const parts: string[] = [];
  const actionPoints = upgrade.effects.reduce(
    (sum, effect) => (effect.type === 'action_points' ? sum + effect.value : sum),
    0,
  );
  if (actionPoints) {
    parts.push(`${actionPoints >= 0 ? '+' : ''}${actionPoints} ОД`);
  }
  for (const effect of upgrade.effects) {
    if (effect.type === 'check_advantage' && effect.value) {
      parts.push(
        effect.value > 0
          ? `+${effect.value} преимущества на проверку сотворения`
          : `${Math.abs(effect.value)} помехи на проверку сотворения`,
      );
    }
    if (effect.type === 'resistance_penetration') {
      parts.push(effect.per_step === true ? `пробитие ${effect.value} за шаг` : `пробитие ${effect.value}`);
    }
    if (effect.type === 'range') {
      parts.push(`дальность за шаг, контроль +${effect.control_base}`);
    }
    if (effect.type === 'resource_spend') {
      parts.push('заём маны предмета');
    }
    if (effect.type === 'state_permanence') {
      parts.push('состояние остаётся');
    }
  }
  if (parts.length === 0) {
    return upgrade.activation === 'passive' ? 'Пассивный источник' : null;
  }

  return `При сотворении: ${parts.join(', ')}`;
});

function spellValueLabel(value: SpellValue): string {
  if (abilitySpecService.isSpellValueParameter(value)) return `параметр ${value.parameter_code}`;

  return ruleViewLabelService.dimensional(value);
}

function limitUnitLabel(unit: string): string {
  return { turn: 'ход', minute: 'мин', hour: 'час' }[unit] ?? unit;
}

function componentLabel(comp: ActionComponent): string {
  if (comp.type === 'resource') {
    const short = resourceShortName(comp.resource_code);

    return short
      ? `${formatAmount(comp.amount)} ${short}`
      : `${comp.label ?? resourceName(comp.resource_code)}: ${formatAmount(comp.amount)}`;
  }
  if (comp.type === 'verbal') return comp.note ? `Вербальный (${comp.note})` : 'Вербальный';
  if (comp.type === 'somatic') {
    const note = comp.note ? ` (${comp.note})` : '';
    const hands = comp.occupy_hands
      ? `, занимает ${comp.occupy_hands} ${comp.occupy_hands === 1 ? 'руку' : 'руки'}`
      : '';

    return `Соматический${note}${hands}`;
  }
  const mode = comp.mode === 'consume' ? 'израсходовать' : 'использовать';
  if (comp.item_code) {
    const name = props.rules.find((r) => r.code === comp.item_code)?.name ?? comp.item_code;

    return `Материальный: ${mode} ${name}`;
  }
  if (comp.keyword_codes?.length) {
    const tags = comp.keyword_codes.map((code) => props.keywords.find((t) => t.code === code)?.name ?? code).join(', ');

    return `Материальный: ${mode} предмет с признаками ${tags}`;
  }

  return comp.description ? `Материальный: ${comp.description}` : 'Материальный';
}

function actionEffectLabel(effect: ActionEffect): string {
  return actionEffectLabelService.describe(effect);
}

function stepName(code: string): string {
  const s = spec.value?.process?.steps.find((st) => st.code === code);

  return s?.name ?? code;
}

const transitionSummary = computed(() => {
  const t = spec.value?.process?.transition;
  if (!t) return '';
  if (t.mode === 'chain') {
    const dir = t.direction === 'forward' ? 'только вперёд' : 'в обе стороны';

    return `Переходы: ±${t.max_shift} шаг(а) (${dir}); повторить шаг можно всегда.`;
  }
  if (t.mode === 'free') return 'Переходы: с любого шага на любой (включая повтор).';
  const edges = (t.edges ?? []).filter((e) => e.from && e.to);
  if (!edges.length) return 'Переходы: не заданы.';

  return `Переходы: ${edges.map((e) => `${stepName(e.from)} → ${stepName(e.to)}`).join(', ')}`;
});

const failureLabel = computed(() => {
  const f = spec.value?.process?.failure;
  if (f === 'restart_from_first') return 'При провале шага — действие начинается заново с первого шага.';
  if (f === 'end_action') return 'При провале шага — действие завершается.';

  return '';
});

const hasGrants = computed(() => {
  const g = spec.value?.grants;

  return !!g && g.length > 0 && g.some((entry) => entry.grants.length > 0);
});

function zoneCostLabel(cost: unknown): string {
  const c = cost as {
    kind: string;
    levels_cost?: number[];
    max_level?: number;
    base_cost?: number;
    step?: number;
    parameter_code?: string;
    per_unit?: number;
  };
  if (c.kind === 'array') return `массив: ${(c.levels_cost ?? []).join(', ')}`;
  if (c.kind === 'progression') return `прогрессия: ${c.base_cost} + (ур−1)×${c.step}, макс. ${c.max_level}`;
  if (c.kind === 'parameter') return `параметр «${c.parameter_code ?? 'x'}» × ${c.per_unit ?? 1}`;
  if (c.kind === 'parameter_table') return `таблица «${c.parameter_code ?? 'x'}»`;
  if (c.kind === 'parameter_sum_tables') return 'сумма таблиц параметров';

  return 'авто-получение';
}

function requirementsSummary(reqs: Requirement[]): string {
  return reqs.map(reqText).join('; ');
}

function reqText(req: Requirement): string {
  switch (req.type) {
    case 'has_ability':
      return `${abilityName(req.ability_code)}${req.min_level ? ` ≥${req.min_level}` : ''}`;
    case 'has_ability_keyword':
      return `${req.min_count} способность(ей) с признаком «${ruleViewLabelService.keywordName(props.keywords, req.keyword_code)}»`;
    case 'has_keyword':
      return `признак «${ruleViewLabelService.keywordName(props.keywords, req.keyword_code)}»`;
    case 'state_absent':
      return ruleViewLabelService.stateAbsentRequirement(req, props.rules);
    case 'has_knowledge':
      return `знание «${KNOWLEDGE_FIELDS.find((field) => field.code === req.field_code)?.name ?? req.field_code}» ≥${req.min_level ?? 1}`;
    case 'characteristic_value':
      return `${ruleViewLabelService.ruleName(props.rules, req.characteristic_code)} ≥ ${ruleViewLabelService.dimensional(req.min)}`;
    case 'has_magic_path':
      return `путь «${ruleViewLabelService.ruleName(props.rules, req.path_code)}»`;
    case 'magic_path_experience':
      return `опыт пути «${ruleViewLabelService.ruleName(props.rules, req.path_code)}» ≥ ${req.min}`;
    case 'keyword_experience':
      return `опыт признаков (${req.keyword_codes
        .map((code) => ruleViewLabelService.ruleName(props.rules, code))
        .join(', ')}) ≥ ${req.min}`;
    case 'resource_limit':
      return `ресурс «${resourceName(req.resource_code)}»${req.min ? ` ≥ ${formatAmount(req.min)}` : ''}`;
    case 'and':
      return `(${req.children.map(reqText).join(' и ')})`;
    case 'or':
      return `(${req.children.map(reqText).join(' или ')})`;
    default:
      return '';
  }
}

function grantLabel(grant: Grant): string {
  return ruleViewLabelService.grant(grant, props.rules, props.keywords);
}
</script>

<template>
  <div v-if="spec">
    <div v-if="type" class="mb-2">
      <v-chip color="primary" variant="tonal" size="small">{{ typeChipLabel }}</v-chip>
      <v-chip v-if="spec?.concomitant" color="secondary" variant="tonal" size="small" class="ml-2">
        Сопутствующее действие
      </v-chip>
    </div>
    <div v-if="props.rule.catalogSection" class="text-body-2 mb-2">Секция: {{ props.rule.catalogSection }}</div>

    <v-card v-if="groupInfo" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-body-2">
          Выбрать:
          <strong>{{
            groupInfo.selectLimit === -1 ? 'без лимита' : groupInfo.selectLimit === 1 ? 'одну' : groupInfo.selectLimit
          }}</strong>
          из {{ groupInfo.members.length }}
        </div>
        <div v-if="groupInfo.members.length" class="text-body-2 text-medium-emphasis mt-1">
          Участники: {{ groupInfo.members.map((m) => m.name).join(', ') }}
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="type === 'action' || type === 'spell'" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Действие</div>
        <div v-for="(comp, index) in resourceComponents" :key="index" class="d-flex align-center ga-2">
          <span>{{ comp.label ?? resourceName(comp.resource_code) }}:</span>
          <strong>{{ formatAmount(comp.amount) }}</strong>
        </div>
        <div v-if="!resourceComponents.length" class="text-medium-emphasis">Без стоимости</div>
        <div v-if="spec?.dodge_efficiency" class="mt-2">
          Эффективность уклонения:
          <strong>{{ DimensionalNumber.from(spec.dodge_efficiency).toString() }}</strong>
        </div>
        <div v-if="spec?.dodge_ranged_penalty" class="mt-2">
          Штраф уклонения от
          {{ spec.dodge_ranged_penalty.profile_type === 'shoot' ? 'выстрела' : spec.dodge_ranged_penalty.profile_type }}
          на дистанции от
          <strong>{{ DimensionalNumber.from(spec.dodge_ranged_penalty.distance).toString() }}</strong
          >: <strong>{{ spec.dodge_ranged_penalty.delta }}</strong> к эффективности
        </div>
        <div v-if="spec?.dodge_soak" class="mt-2">
          Смягчение от характеристики:
          <strong>{{ spec.dodge_soak }}</strong>
        </div>
        <div v-if="nonResourceComponents.length && type !== 'spell'" class="mt-2">
          <div class="text-body-2 text-medium-emphasis mb-1">Компоненты</div>
          <div class="d-flex flex-wrap ga-2">
            <v-chip v-for="(comp, index) in nonResourceComponents" :key="index" size="small" variant="outlined">
              {{ componentLabel(comp) }}
            </v-chip>
          </div>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="actionEffects.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Эффекты действия</div>
        <div v-for="(effect, index) in actionEffects" :key="index" class="text-body-2">
          {{ actionEffectLabel(effect) }}
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="type === 'process' && spec.process" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Процесс</div>
        <div v-if="spec.process.start_step_code" class="text-body-2 mb-1">
          Начало: <strong>{{ stepName(spec.process.start_step_code) }}</strong>
        </div>
        <div class="text-body-2 mb-2">{{ transitionSummary }}</div>
        <v-list density="compact">
          <v-list-item
            v-for="(step, index) in processLadderSteps"
            :key="step.code"
            class="ability-card__step-item"
            :title="`${index + 1}. ${step.name}`"
          >
            <template #subtitle>
              <div class="ability-card__step-desc">{{ step.description }}</div>
              <div v-if="step.costs?.length" class="ability-card__step-cost">
                {{ step.costs.map((c) => formatStepCost(c)).join(', ') }}
              </div>
            </template>
          </v-list-item>
        </v-list>
        <div v-if="processExitSteps.length" class="text-subtitle-2 mb-1">Выход</div>
        <v-list v-if="processExitSteps.length" density="compact">
          <v-list-item
            v-for="step in processExitSteps"
            :key="step.code"
            class="ability-card__step-item"
            :title="step.name"
          >
            <template #subtitle>
              <div class="ability-card__step-desc">{{ step.description }}</div>
              <div v-if="step.costs?.length" class="ability-card__step-cost">
                {{ step.costs.map((c) => formatStepCost(c)).join(', ') }}
              </div>
            </template>
          </v-list-item>
        </v-list>
        <div v-if="spec.process.failure" class="text-body-2 text-medium-emphasis mt-1">
          {{ failureLabel }}
        </div>
        <div v-if="spec.process.completion_effects?.length" class="text-body-2 text-medium-emphasis mt-2">
          После завершения:
          <div v-for="(effect, index) in spec.process.completion_effects" :key="index">
            {{ actionEffectLabel(effect) }}
          </div>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="type === 'spell' && spec.spell" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Заклинание</div>
        <div class="d-flex align-center ga-2 mb-1">
          <span>Мощь:</span>
          <strong>{{ spellValueLabel(spec.spell.power) }}</strong>
        </div>
        <div class="d-flex align-center ga-2 mb-1">
          <span>Контроль:</span>
          <strong>{{ spellValueLabel(spec.spell.control) }}</strong>
        </div>
        <div v-if="hitResolutionLabel" class="mb-1">Попадание: {{ hitResolutionLabel }}</div>
        <div v-if="spellDamageText" class="mb-1">Урон: {{ spellDamageText }}</div>
        <div class="mb-1">Продолжительность: {{ durationLabel }}</div>
        <div v-if="nonResourceComponents.length" class="d-flex flex-wrap ga-2">
          <v-chip v-for="(comp, index) in nonResourceComponents" :key="index" size="small" variant="outlined">
            {{ componentLabel(comp) }}
          </v-chip>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="Object.keys(spec.zones ?? {}).length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Цена</div>
        <div v-for="(cost, zone) in spec.zones" :key="zone" class="text-body-2">
          <strong>{{ zoneLabel(zone) }}</strong
          >: {{ zoneCostLabel(cost) }}
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="spec.requirements?.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Требования</div>
        <div v-for="entry in sortedRequirements" :key="`r-${entry.level}`" class="text-body-2">
          {{ entry.level === 1 ? 'Получение' : `Уровень ${entry.level}` }}:
          {{ requirementsSummary(entry.requirements) }}
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="hasGrants" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Дары</div>
        <div v-for="entry in sortedGrants" :key="`l-${entry.level}`" class="text-body-2">
          {{ entry.level === 1 ? 'Получение' : `Уровень ${entry.level}` }}:
          <span v-for="(grant, index) in entry.grants" :key="index">
            {{ grantLabel(grant) }}<template v-if="grant.permanent === false"> (только уровень)</template
            >{{ index < entry.grants.length - 1 ? '; ' : '' }}
          </span>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="spec.parent_ability_code || spellUpgrade" variant="tonal" class="mb-3">
      <v-card-text>
        <div v-if="spec.parent_ability_code" class="text-body-2">
          Улучшение: <strong>{{ abilityName(spec.parent_ability_code) }}</strong>
        </div>
        <div v-if="spellUpgradeCastLabel" class="text-body-2 mt-1">{{ spellUpgradeCastLabel }}</div>
        <div v-if="spellUpgradeChainLabel" class="text-body-2 mt-1">{{ spellUpgradeChainLabel }}</div>
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
/* Переносы строк внутри описаний шага процесса. */
.ability-card__step-desc,
.ability-card__step-cost {
  white-space: pre-line;
  overflow-wrap: anywhere;
  word-break: break-word;
}
/* Vuetify режет подзаголовок одной строкой (`-webkit-line-clamp: 1`). */
.ability-card__step-item :deep(.v-list-item-subtitle) {
  display: block;
  -webkit-line-clamp: none;
  white-space: normal;
  overflow: visible;
  text-overflow: clip;
}
</style>
