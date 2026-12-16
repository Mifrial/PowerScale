<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardRulesetsAdminApi } from '@/modules/Cards/Card/init';
import { manifestTemplateService } from '@/modules/Cards/Card/Service/Instance/manifestTemplateService';
import { manifestValidationService } from '@/modules/Cards/Card/Service/Instance/manifestValidationService';
import ManifestEditor from '@/modules/Cards/Card/Component/ManifestEditor.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const route = useRoute();
const router = useRouter();
const record = ref<RuleSetRecord | null>(null);
const draft = ref<RuleSetManifest | null>(null);
const loading = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const errors = ref<string[]>([]);
const newCode = ref('');
const newTitle = ref('');

const recordId = computed(() => (route.params.id === undefined ? null : Number(route.params.id)));
const isNew = computed(() => recordId.value === null);
const dirty = computed(
  () =>
    record.value !== null &&
    draft.value !== null &&
    JSON.stringify(draft.value) !== JSON.stringify(record.value.manifest),
);
const canCreate = computed(() => newCode.value.trim() !== '' && newTitle.value.trim() !== '' && !saving.value);

async function load(): Promise<void> {
  if (recordId.value === null) return;
  loading.value = true;
  error.value = null;
  try {
    const loaded = await getCardRulesetsAdminApi().get(recordId.value);
    record.value = loaded;
    draft.value = cloneData(loaded.manifest);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить систему правил';
  } finally {
    loading.value = false;
  }
}

function descriptionFor(caught: unknown): string {
  if (!(caught instanceof ActionFailure)) return caught instanceof Error ? caught.message : 'Не удалось сохранить';
  const details = caught.details;
  if (!details || typeof details !== 'object') return caught.message;
  const kind = 'kind' in details && typeof details.kind === 'string' ? details.kind : '';
  const code = 'code' in details && typeof details.code === 'string' ? details.code : '';
  const modeCode = 'modeCode' in details && typeof details.modeCode === 'string' ? details.modeCode : '';
  const typeCode = 'typeCode' in details && typeof details.typeCode === 'string' ? details.typeCode : '';
  if (kind !== '') {
    return `${caught.message}: ${kind} ${code}${modeCode ? ` (режим ${modeCode})` : ''}${typeCode ? ` (тип ${typeCode})` : ''}`;
  }

  return caught.message;
}

async function save(): Promise<void> {
  if (!record.value || !draft.value) return;
  const validation = manifestValidationService.validate(draft.value);
  if (validation.length > 0) {
    errors.value = validation;

    return;
  }
  saving.value = true;
  errors.value = [];
  try {
    const saved = await getCardRulesetsAdminApi().update(record.value.id, draft.value);
    record.value = saved;
    draft.value = cloneData(saved.manifest);
  } catch (caught) {
    errors.value = [descriptionFor(caught)];
  } finally {
    saving.value = false;
  }
}

function reset(): void {
  if (!record.value) return;
  draft.value = cloneData(record.value.manifest);
  errors.value = [];
}

async function createNew(): Promise<void> {
  if (!canCreate.value) return;
  const manifest = manifestTemplateService.createNew(newCode.value, newTitle.value);
  const validation = manifestValidationService.validate(manifest);
  if (validation.length > 0) {
    errors.value = validation;

    return;
  }
  saving.value = true;
  errors.value = [];
  try {
    const created = await getCardRulesetsAdminApi().create(manifest);
    await router.replace({ name: 'CardRulesetEdit', params: { id: created.id } });
  } catch (caught) {
    errors.value = [descriptionFor(caught)];
  } finally {
    saving.value = false;
  }
}

watch(
  () => route.params.id,
  () => {
    errors.value = [];
    void load();
  },
);

onMounted(load);
</script>

<template>
  <v-container>
    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>

    <div v-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>

    <v-card v-else-if="isNew" class="pa-4 card-ruleset-editor__new">
      <h1 class="text-h6 mb-3">Новая система правил</h1>
      <v-alert v-if="errors.length > 0" type="error" class="mb-3">
        <div v-for="message in errors" :key="message">{{ message }}</div>
      </v-alert>
      <v-text-field v-model="newCode" label="Код системы" />
      <v-text-field v-model="newTitle" label="Название системы" />
      <div class="d-flex justify-end ga-2 mt-3">
        <v-btn variant="text" @click="router.push({ name: 'CardRulesets' })">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canCreate" :loading="saving" @click="createNew">Создать</v-btn>
      </div>
    </v-card>

    <template v-else-if="record && draft">
      <ManifestEditor
        :record="record"
        :model-value="draft"
        :saving="saving"
        :dirty="dirty"
        :errors="errors"
        @update:model-value="draft = $event"
        @save="save"
        @reset="reset"
      />
    </template>
  </v-container>
</template>

<style scoped>
.card-ruleset-editor__new {
  max-width: 560px;
}
</style>
