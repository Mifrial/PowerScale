<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useRuleStore } from '@/modules/Roleplay/Rule/Store/rules';
import { useDraftRuleStore } from '@/modules/Roleplay/Rule/Store/draftRules';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { ruleDiffService, ruleReferenceService, useRuleHostContext } from '@/modules/Roleplay/Rule/init';
import SimpleRuleEditor from '@/modules/Roleplay/Rule/Component/Editors/SimpleRuleEditor.vue';
import CharacteristicEditor from '@/modules/Roleplay/Rule/Component/Editors/CharacteristicEditor.vue';
import ResourceEditor from '@/modules/Roleplay/Rule/Component/Editors/ResourceEditor.vue';
import AbilityEditor from '@/modules/Roleplay/Rule/Component/Editors/AbilityEditor.vue';
import CatalogPlacementEditor from '@/modules/Roleplay/Rule/Component/Editors/CatalogPlacementEditor.vue';
import ItemEditor from '@/modules/Roleplay/Rule/Component/Editors/ItemEditor.vue';
import RaceEditor from '@/modules/Roleplay/Rule/Component/Editors/RaceEditor.vue';
import SpeciesEditor from '@/modules/Roleplay/Rule/Component/Editors/SpeciesEditor.vue';
import BodyPlanEditor from '@/modules/Roleplay/Rule/Component/Editors/BodyPlanEditor.vue';
import PointsEditor from '@/modules/Roleplay/Rule/Component/Editors/PointsEditor.vue';
import DamageTypeEditor from '@/modules/Roleplay/Rule/Component/Editors/DamageTypeEditor.vue';
import StateEditor from '@/modules/Roleplay/Rule/Component/Editors/StateEditor.vue';
import PoisonEditor from '@/modules/Roleplay/Rule/Component/Editors/PoisonEditor.vue';
import WeaponFamilyEditor from '@/modules/Roleplay/Rule/Component/Editors/Item/WeaponFamilyEditor.vue';
import ItemModifierEditor from '@/modules/Roleplay/Rule/Component/Editors/ItemModifierEditor.vue';
import ItemModifierTypeEditor from '@/modules/Roleplay/Rule/Component/Editors/ItemModifierTypeEditor.vue';
import CheckEditor from '@/modules/Roleplay/Rule/Component/Editors/CheckEditor.vue';
import MagicPathEditor from '@/modules/Roleplay/Rule/Component/Editors/MagicPathEditor.vue';
import MarkerRuleEditor from '@/modules/Roleplay/Rule/Component/Editors/MarkerRuleEditor.vue';
import LanguageEditor from '@/modules/Roleplay/Rule/Component/Editors/LanguageEditor.vue';
import ScriptEditor from '@/modules/Roleplay/Rule/Component/Editors/ScriptEditor.vue';
import EthnicityEditor from '@/modules/Roleplay/Rule/Component/Editors/EthnicityEditor.vue';
import AgeEditor from '@/modules/Roleplay/Rule/Component/Editors/AgeEditor.vue';
import RuleConflictDialog from '@/modules/Roleplay/Rule/Component/RuleConflictDialog.vue';
import { RULE_TYPES } from '@/modules/Roleplay/Rule/Constant/RULE_TYPES';
import { RULE_CONTENT_STATUS_OPTIONS } from '@/modules/Roleplay/Rule/Constant/RULE_CONTENT_STATUS_OPTIONS';
import { ruleDraftService } from '@/modules/Roleplay/Rule/Service/Instance/ruleDraftService';
import { ruleValidationService } from '@/modules/Roleplay/Rule/Service/Instance/ruleValidationService';
import { ruleToForm } from '@/modules/Roleplay/Rule/Utils/Rule/ruleToForm';
import type { RuleType } from '@/modules/Roleplay/Rule/Enum/RuleType';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { RuleFormState } from '@/modules/Roleplay/Rule/Dto/RuleFormState';
import type { RuleMechanicRef } from '@/modules/Roleplay/Rule/Dto/RuleMechanicRef';
import RuleMechanicsEditor from '@/modules/Roleplay/Rule/Component/Editors/RuleMechanicsEditor.vue';
import { getMechanicApi } from '@/modules/Roleplay/Mechanic/init';

const route = useRoute();
const router = useRouter();
const store = useRuleStore();
const draftStore = useDraftRuleStore();
const { keywords, fetchTags } = useKeywords();
const ruleHost = useRuleHostContext();
const { signal } = useAbortable();

const code = computed(() => route.params.code as string);
const ctx = computed(() => route.params.ctx as string);
const routeRuleCode = computed(() => route.params.ruleCode as string);
const routeKey = computed(() => `${code.value}|${ctx.value}|${routeRuleCode.value}`);
const isEdit = computed(() => !!routeRuleCode.value && routeRuleCode.value !== 'new');
const isRevisionContext = computed(() => !!ctx.value && ctx.value !== 'draft');

const spaceId = computed(() => ruleHost.value.spaceId ?? 0);
const characteristics = computed(() =>
  ruleReferenceService.characteristicOptions(ruleHost.value.effectiveRules, spaceId.value),
);
const type = ref<RuleType>('simple');
const name = ref('');
const ruleCode = ref('');
const loadedCode = ref('');
const description = ref('');
const mechanics = ref<RuleMechanicRef[]>([]);
const loadedMechanics = ref<RuleMechanicRef[]>([]);
const keywordIds = ref<number[]>([]);

const spec = ref<RuleSpec | null>(null);
const catalogSection = ref<string | null>(null);
const catalogSortOrder = ref(100);
const contentStatus = ref('needs_work');
const contentNote = ref('');
const active = ref<boolean | undefined>(undefined);
const saving = ref(false);
const loading = ref(true);
const error = ref<string | null>(null);
const saveError = ref<string | null>(null);
const formRef = ref<{ validate: () => Promise<{ valid: boolean }> } | null>(null);
const mechanicsEditorRef = ref<{ commitPayloads: () => boolean } | null>(null);
const payloadError = ref<string | null>(null);
const storageToast = ref(false);

const showConflictDialog = ref(false);
const conflictRuleName = ref('');
const loadedStorageId = ref<number | null>(null);
const baseLoaded = ref<string | null>(null);

const mechanicOptions = ref<{ title: string; value: number }[]>([]);
const keywordOptions = computed(() => keywords.value.map((t) => ({ title: t.name, value: t.id })));
const keywordCodeOptions = computed(() => keywords.value.map((t) => ({ title: t.name, value: t.code })));
const keywordCodeById = computed(() => new Map(keywords.value.map((k) => [k.id, k.code])));
const modifierTypeOptions = computed(() =>
  ruleHost.value.effectiveRules
    .filter((rule) => rule.type === 'item_modifier_type')
    .map((rule) => ({ title: rule.name, value: rule.code })),
);

/** Безопасное извлечение costs из spec для редактора семей оружия. */
const weaponFamilySpec = computed(() => {
  const s = spec.value;

  return s && 'costs' in s ? s.costs : [2, 4, 6];
});

function applyForm(form: RuleFormState) {
  type.value = form.type;
  name.value = form.name;
  ruleCode.value = form.code;
  loadedCode.value = form.loadedCode;
  description.value = form.description;
  mechanics.value = form.mechanics;
  loadedMechanics.value = form.mechanics.map((row) => ({ ...row }));
  keywordIds.value = form.keywordIds;
  spec.value = form.spec;
  catalogSection.value = form.catalogSection;
  catalogSortOrder.value = form.catalogSortOrder;
  contentStatus.value = form.contentStatus;
  contentNote.value = form.contentNote;
  active.value = form.active;
}

async function resolveRoute(): Promise<void> {
  const key = `${code.value}|${ctx.value}|${routeRuleCode.value}`;
  if (baseLoaded.value === key) return;
  baseLoaded.value = key;

  loading.value = true;
  error.value = null;
  loadedStorageId.value = null;

  try {
    const catalog = await getMechanicApi().getMechanics(signal.value);
    mechanicOptions.value = catalog.map((m) => ({ title: `${m.name} (v${m.version})`, value: m.id }));

    await fetchTags(signal.value);

    if (isEdit.value) {
      const found = ruleHost.value.effectiveRules.find((r) => r.code === routeRuleCode.value);
      if (found) {
        loadedStorageId.value = found.id;
        applyForm(ruleToForm(found));
      } else {
        const rule = await store.fetchRule(routeRuleCode.value, signal.value);
        loadedStorageId.value = rule.id;
        applyForm(ruleToForm(rule));
      }

      if (isRevisionContext.value && draftHasRule(routeRuleCode.value)) {
        conflictRuleName.value = name.value;
        showConflictDialog.value = true;
      }
    } else {
      // Новое правило: предзаполняем из query (например «Оформить как правило» из записей
      // кастомных правил персонажа передаёт name/description/type).
      const q = route.query;
      if (typeof q.name === 'string') name.value = q.name;
      if (typeof q.description === 'string') description.value = q.description;
      if (typeof q.type === 'string' && isRuleType(q.type)) type.value = q.type;
      mechanics.value = [];
      loadedMechanics.value = [];
      catalogSection.value = null;
      catalogSortOrder.value = 100;
      contentStatus.value = 'needs_work';
      contentNote.value = '';
      active.value = true;
    }
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    error.value = e instanceof Error ? e.message : 'Ошибка загрузки правила';
  } finally {
    loading.value = false;
  }
}

function retry() {
  baseLoaded.value = null;
  resolveRoute();
}

function draftHasRule(code: string): boolean {
  if (!spaceId.value) return false;

  return draftStore.getDraftRules(spaceId.value).some((r) => r.code === code);
}

function confirmConflict() {
  showConflictDialog.value = false;
  conflictRuleName.value = '';
}

/** Является ли строка допустимым типом правила (для предзаполнения формы из query). */
function isRuleType(value: string): value is RuleType {
  return RULE_TYPES.some((option) => option.value === value);
}

function cancelConflict() {
  showConflictDialog.value = false;
  conflictRuleName.value = '';
  router.back();
}

onMounted(() => {
  if (draftStore.storageDiscarded) {
    storageToast.value = true;
    draftStore.acknowledgeStorageDiscarded();
  }
  void resolveRoute();
});
watch(() => [route.params.code, route.params.ctx, route.params.ruleCode], resolveRoute);

function commitPayloads(): boolean {
  payloadError.value = null;
  try {
    mechanicsEditorRef.value?.commitPayloads();

    return true;
  } catch (caught) {
    payloadError.value = caught instanceof Error ? caught.message : 'Некорректный JSON payload механики';

    return false;
  }
}

async function save() {
  if (!name.value.trim()) return;
  const formCheck = await formRef.value?.validate();
  if (formCheck && !formCheck.valid) return;
  if (!commitPayloads()) return;
  saving.value = true;
  saveError.value = null;
  try {
    const rule = ruleDraftService.createDraft({
      isEdit: isEdit.value,
      id: loadedStorageId.value,
      type: type.value,
      name: name.value,
      code: ruleCode.value,
      loadedCode: loadedCode.value,
      description: description.value,
      spaceId: spaceId.value,
      spec: spec.value,
      keywordIds: keywordIds.value,
      mechanics: mechanics.value,
      loadedMechanics: loadedMechanics.value,
      catalogSection: catalogSection.value,
      catalogSortOrder: catalogSortOrder.value,
      contentStatus: contentStatus.value,
      contentNote: contentNote.value,
      active: active.value,
    });
    const canDropNoOp = !isRevisionContext.value;
    const base = ruleHost.value.publishedRules.find((entry) => entry.code === rule.code);
    const wasRemoved = draftStore.getRemovedCodes(spaceId.value).includes(rule.code);
    if (canDropNoOp && base && !wasRemoved && ruleDiffService.samePayload(rule, base)) {
      draftStore.removeRule(spaceId.value, rule.code);
    } else {
      const rest = ruleHost.value.effectiveRules.filter((entry) => entry.code !== rule.code);
      const blocking = ruleValidationService.blockingMessagesForRule(
        ruleValidationService.validateCatalog([...rest, rule], keywords.value),
        rule.code,
      );
      if (blocking[0]) {
        saveError.value = blocking[0];

        return;
      }
      draftStore.saveRule(spaceId.value, rule);
    }
    router.push(`/space/${code.value}/draft/rules/${encodeURIComponent(rule.code)}`);
  } catch {
    saveError.value = 'Не удалось сохранить черновик';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-container>
    <div v-if="!loading && !error" class="d-flex align-center mb-4">
      <h1 class="text-h5">{{ isEdit ? 'Редактирование правила' : 'Создание правила' }}</h1>
      <v-spacer />
      <v-chip color="warning" variant="tonal" size="small"> Черновик </v-chip>
      <v-chip v-if="isRevisionContext" class="ml-2" variant="tonal" size="small">
        База: версия {{ route.params.ctx }}
      </v-chip>
    </div>

    <v-alert v-if="!loading && !error && saveError" type="error" class="mb-4" closable @click:close="saveError = null">
      {{ saveError }}
    </v-alert>

    <v-card v-if="!loading && !error">
      <v-form ref="formRef" @submit.prevent="save">
        <v-card-text>
          <v-select
            v-if="!isEdit"
            v-model="type"
            :items="RULE_TYPES"
            label="Тип правила"
            :rules="[(v) => !!v || 'Обязательное поле']"
          />
          <v-select
            v-model="contentStatus"
            :items="RULE_CONTENT_STATUS_OPTIONS"
            item-title="title"
            item-value="value"
            label="Редакционный статус"
            density="compact"
            class="mt-2"
            hide-details
          />
          <v-textarea
            v-model="contentNote"
            label="Комментарий разработки"
            density="compact"
            class="mt-2"
            rows="2"
            auto-grow
            hide-details
          />

          <SimpleRuleEditor
            v-if="type === 'simple' || type === 'source'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            class="mt-4"
          />

          <CharacteristicEditor
            v-else-if="type === 'characteristic'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
          />

          <ResourceEditor
            v-else-if="type === 'resource'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <AbilityEditor
            v-else-if="type === 'ability'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
            :catalog-section="catalogSection"
            :catalog-sort-order="catalogSortOrder"
            :sections="ruleHost.sections ?? []"
            @update:catalog-section="catalogSection = $event"
            @update:catalog-sort-order="catalogSortOrder = $event"
          />

          <ItemEditor
            v-else-if="type === 'item'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
          />

          <RaceEditor
            v-else-if="type === 'race'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rule-code="ruleCode"
            :rules="ruleHost.effectiveRules"
          />

          <SpeciesEditor
            v-else-if="type === 'species'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rule-code="ruleCode"
            :rules="ruleHost.effectiveRules"
          />

          <BodyPlanEditor
            v-else-if="type === 'body_plan'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <PointsEditor
            v-else-if="type === 'points'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
          />

          <DamageTypeEditor
            v-else-if="type === 'damage_type'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <StateEditor
            v-else-if="type === 'state'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :keyword-code-options="keywordCodeOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
          />

          <PoisonEditor
            v-else-if="type === 'poison'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
          />

          <WeaponFamilyEditor
            v-else-if="type === 'weapon_family'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            :spec="{ costs: weaponFamilySpec }"
            @update:spec="(s) => (spec = s)"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
          />

          <ItemModifierEditor
            v-else-if="type === 'item_modifier'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :keyword-code-by-id="keywordCodeById"
            :type-options="modifierTypeOptions"
            :characteristics="characteristics"
          />

          <ItemModifierTypeEditor
            v-else-if="type === 'item_modifier_type'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
          />

          <MagicPathEditor
            v-else-if="type === 'magic_path'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <CheckEditor
            v-else-if="type === 'check'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <MarkerRuleEditor
            v-else-if="type === 'sense'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
          />

          <LanguageEditor
            v-else-if="type === 'language'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <ScriptEditor
            v-else-if="type === 'script'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
          />

          <EthnicityEditor
            v-else-if="type === 'ethnicity'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :rules="ruleHost.effectiveRules"
          />

          <AgeEditor
            v-else-if="type === 'age'"
            :key="routeKey"
            v-model:name="name"
            v-model:code="ruleCode"
            :code-disabled="isEdit"
            v-model:description="description"
            v-model:keywordIds="keywordIds"
            v-model:spec="spec"
            :mechanic-options="mechanicOptions"
            :keyword-options="keywordOptions"
            :space-id="spaceId"
            :rules="ruleHost.effectiveRules"
          />

          <div v-else class="text-body-2 text-medium-emphasis text-center pa-8">
            Редактор для типа "{{ type }}" будет реализован позже
          </div>

          <RuleMechanicsEditor
            ref="mechanicsEditorRef"
            v-model:mechanics="mechanics"
            :loaded-mechanics="loadedMechanics"
            :mechanic-options="mechanicOptions"
            :is-new="!isEdit"
            :error="payloadError"
          />

          <v-expansion-panels v-if="type !== 'ability'" multiple>
            <CatalogPlacementEditor
              :catalog-section="catalogSection"
              :catalog-sort-order="catalogSortOrder"
              :sections="ruleHost.sections ?? []"
              @update:catalog-section="catalogSection = $event"
              @update:catalog-sort-order="catalogSortOrder = $event"
            />
          </v-expansion-panels>
        </v-card-text>

        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="router.back()">Отмена</v-btn>
          <v-btn color="primary" type="submit" :loading="saving">Сохранить</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>

    <div v-else-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <div v-else-if="error" class="text-center pa-8">
      <v-icon icon="mdi-alert-circle" size="64" color="error" class="mb-4" />
      <p class="text-body-1 mb-4">{{ error }}</p>
      <v-btn color="primary" @click="retry">Попробовать снова</v-btn>
    </div>

    <RuleConflictDialog
      v-model:open="showConflictDialog"
      :rule-name="conflictRuleName"
      :base-version="ctx"
      @confirm="confirmConflict"
      @cancel="cancelConflict"
    />
    <v-snackbar v-model="storageToast" color="error" timeout="4000">
      Черновик правил в браузере повреждён и сброшен
    </v-snackbar>
  </v-container>
</template>
