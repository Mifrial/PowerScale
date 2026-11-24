<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import { slugify } from '@/modules/Roleplay/Rule/init';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import { packFilterFields } from '@/modules/Roleplay/Bestiary/Constant/Grid/packs/filterFields';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import { useBestiaryCrumbStore } from '@/modules/Roleplay/Bestiary/Store/crumbs';
import { BestiaryApiError } from '@/modules/Roleplay/Bestiary/Dto/BestiaryApiError';

const MIN_NAME_LENGTH = 4;
const MIN_CODE_LENGTH = 4;

const nameRules = [(value: string) => value.trim().length >= MIN_NAME_LENGTH || 'Минимум 4 символа'];
const codeRules = [(value: string) => value.trim().length >= MIN_CODE_LENGTH || 'Минимум 4 символа'];

const router = useRouter();
const filters = ref<Record<string, FilterValue>>({ scope: 'shared' });
const packs = ref<BestiaryPack[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const createOpen = ref(false);
const newCode = ref('');
const newName = ref('');
let requestId = 0;

const scope = computed<BestiaryScope>(() => (filters.value.scope === 'personal' ? 'personal' : 'shared'));
const query = computed(() => (typeof filters.value.q === 'string' ? filters.value.q.trim() : ''));
const nameValid = computed(() => newName.value.trim().length >= MIN_NAME_LENGTH);
const codeValid = computed(() => newCode.value.trim().length >= MIN_CODE_LENGTH);
const canCreate = computed(() => nameValid.value && codeValid.value);

function generateCode(): void {
  newCode.value = slugify(newName.value);
}

onMounted(load);

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const page = await getBestiaryPackApi().findPackPage({
      scope: scope.value,
      query: query.value || undefined,
      limit: 100,
    });
    if (current !== requestId) return;
    packs.value = page.items;
  } catch (exception) {
    if (current !== requestId) return;
    error.value = exception instanceof BestiaryApiError ? exception.message : 'Не удалось загрузить паки';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
  void load();
}

async function create(): Promise<void> {
  if (!canCreate.value) return;
  await getBestiaryPackApi().createPack({
    code: newCode.value.trim(),
    name: newName.value.trim(),
    description: '',
    icon: 'mdi-paw',
    scope: scope.value,
    sortOrder: 0,
  });
  createOpen.value = false;
  newCode.value = '';
  newName.value = '';
  await load();
}

function open(pack: BestiaryPack): void {
  useBestiaryCrumbStore().setPack(pack.id, pack.name);
  void router.push({ name: 'BestiaryPack', params: { packId: pack.id } });
}
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn color="primary" size="small" prepend-icon="mdi-plus" @click="createOpen = true">Новый пак</v-btn>
    </Teleport>

    <v-card>
      <v-card-text>
        <FilterBar
          :fields="packFilterFields"
          :model-value="filters"
          placeholder="Поиск паков"
          @update:model-value="onFilterChange"
        />
        <v-alert v-if="error" type="error" variant="tonal" class="mt-4">{{ error }}</v-alert>
        <v-progress-linear v-if="loading" class="mt-4" indeterminate />
        <v-list v-else class="mt-4">
          <v-list-item
            v-for="pack in packs"
            :key="pack.id"
            :title="pack.name"
            :subtitle="pack.code"
            @click="open(pack)"
          >
            <template #prepend>
              <v-icon :icon="pack.icon || 'mdi-paw'" />
            </template>
          </v-list-item>
          <v-list-item v-if="packs.length === 0" title="Паков пока нет" />
        </v-list>
      </v-card-text>
    </v-card>

    <v-dialog v-model="createOpen" max-width="480">
      <v-card>
        <v-card-title>Новый пак</v-card-title>
        <v-card-text class="d-flex flex-column ga-4">
          <v-text-field v-model="newName" label="Название" :rules="nameRules">
            <template #append-inner>
              <v-btn
                icon="mdi-auto-fix"
                size="small"
                variant="text"
                density="compact"
                title="Сгенерировать код из названия"
                :disabled="!nameValid"
                @click="generateCode"
              />
            </template>
          </v-text-field>
          <v-text-field v-model="newCode" label="Код" :rules="codeRules" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="createOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="!canCreate" @click="create">Создать</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
