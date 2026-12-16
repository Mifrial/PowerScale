<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardRulesetsAdminApi } from '@/modules/Cards/Card/init';
import { manifestTemplateService } from '@/modules/Cards/Card/Service/Instance/manifestTemplateService';

const router = useRouter();
const records = ref<RuleSetRecord[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const search = ref('');
const createOpen = ref(false);
const code = ref('');
const title = ref('');
const saving = ref(false);
const dialogError = ref<string | null>(null);

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase();
  if (q === '') return records.value;

  return records.value.filter(
    (record) => record.code.toLowerCase().includes(q) || record.manifest.title.toLowerCase().includes(q),
  );
});
const canCreate = computed(() => code.value.trim() !== '' && title.value.trim() !== '' && !saving.value);

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    records.value = await getCardRulesetsAdminApi().getList();
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить системы правил';
  } finally {
    loading.value = false;
  }
}

function openCreate(): void {
  code.value = '';
  title.value = '';
  dialogError.value = null;
  createOpen.value = true;
}

async function create(): Promise<void> {
  if (!canCreate.value) return;
  saving.value = true;
  dialogError.value = null;
  try {
    const manifest = manifestTemplateService.createNew(code.value, title.value);
    const created = await getCardRulesetsAdminApi().create(manifest);
    createOpen.value = false;
    await router.push({ name: 'CardRulesetEdit', params: { id: created.id } });
  } catch (caught) {
    dialogError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось создать систему правил';
  } finally {
    saving.value = false;
  }
}

async function toggleActive(record: RuleSetRecord): Promise<void> {
  try {
    await getCardRulesetsAdminApi().setActive(record.id, !record.active);
    await load();
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось изменить активность';
  }
}

function edit(record: RuleSetRecord): void {
  void router.push({ name: 'CardRulesetEdit', params: { id: record.id } });
}

onMounted(load);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn color="primary" size="small" prepend-icon="mdi-plus" @click="openCreate">Новая система</v-btn>
    </Teleport>

    <div class="d-flex flex-wrap ga-2 align-center mb-4">
      <v-text-field
        v-model="search"
        label="Поиск систем правил"
        density="compact"
        hide-details
        prepend-inner-icon="mdi-magnify"
        class="card-rulesets-page__search"
      />
    </div>

    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>
    <v-progress-linear v-if="loading" class="mb-4" indeterminate />

    <v-card>
      <v-list>
        <v-list-item v-for="record in filtered" :key="record.id" :title="record.manifest.title" :subtitle="record.code">
          <template #append>
            <div class="d-flex align-center ga-2">
              <v-chip size="small" :color="record.active ? 'success' : 'default'" variant="tonal">
                {{ record.active ? 'активна' : 'выключена' }}
              </v-chip>
              <v-btn size="small" variant="text" prepend-icon="mdi-pencil" @click="edit(record)">Открыть</v-btn>
              <v-btn size="small" variant="text" @click="toggleActive(record)">
                {{ record.active ? 'Выключить' : 'Включить' }}
              </v-btn>
            </div>
          </template>
        </v-list-item>
        <v-list-item v-if="filtered.length === 0 && !loading" title="Системы правил не найдены" />
      </v-list>
    </v-card>

    <v-dialog v-model="createOpen" max-width="480">
      <v-card>
        <v-card-title>Новая система правил</v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-alert v-if="dialogError" type="error" density="compact">{{ dialogError }}</v-alert>
          <v-text-field v-model="code" label="Код (латиница, цифры, _, -)" density="comfortable" />
          <v-text-field v-model="title" label="Название" density="comfortable" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="createOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="!canCreate" :loading="saving" @click="create">Создать</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

<style scoped>
.card-rulesets-page__search {
  max-width: 420px;
}
</style>
