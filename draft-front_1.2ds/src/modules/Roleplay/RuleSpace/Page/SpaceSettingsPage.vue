<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useSpaceStore } from '@/modules/Roleplay/RuleSpace/Store/spaces';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import type { Space } from '@/modules/Roleplay/RuleSpace/Dto/Space';
import type { PublishedRead } from '@/modules/Roleplay/RuleSpace/Enum/PublishedRead';
import { PUBLISHED_READ_OPTIONS } from '@/modules/Roleplay/RuleSpace/Constant/publishedReadOptions';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';

const router = useRouter();
const store = useSpaceStore();
const { currentUser } = useCurrentUser();
const { signal } = useAbortable();

const space = ref<Space | null>(null);
const name = ref('');
const description = ref('');
const publishedRead = ref<PublishedRead>('owner');
const osPointsLimit = ref<number | null>(null);
const orPointsLimit = ref<number | null>(null);
const moneyLimit = ref<number | null>(null);
const saving = ref(false);
const showDeactivateDialog = ref(false);
const deactivating = ref(false);
const actionError = ref<string | null>(null);

const canDeactivate = computed(
  () =>
    space.value !== null &&
    (space.value.ownerId === currentUser.value?.id ||
      accessService.hasAnyPermission(currentUser.value, ['space.edit_all'])),
);

onMounted(() => {
  // Пространство уже загружено layout-ом SpaceContextLayout на уровне :code
  space.value = store.currentSpace;
  if (space.value) {
    name.value = space.value.name;
    description.value = space.value.description;
    publishedRead.value = space.value.publishedRead;
    osPointsLimit.value = space.value.osPointsLimit ?? null;
    orPointsLimit.value = space.value.orPointsLimit ?? null;
    moneyLimit.value = space.value.moneyLimit ?? null;
  }
});

async function save() {
  if (!name.value.trim() || !space.value) return;
  saving.value = true;
  actionError.value = null;
  try {
    await store.updateSpace(
      space.value.id,
      {
        name: name.value,
        description: description.value,
        publishedRead: publishedRead.value,
        osPointsLimit: osPointsLimit.value,
        orPointsLimit: orPointsLimit.value,
        moneyLimit: moneyLimit.value,
      },
      signal.value,
    );
    router.push(`/space/${space.value.code}`);
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    actionError.value = 'Не удалось сохранить настройки';
  } finally {
    saving.value = false;
  }
}

async function deactivate() {
  if (!space.value) return;
  deactivating.value = true;
  actionError.value = null;
  try {
    await store.deactivateSpace(space.value.id, signal.value);
    router.push('/spaces');
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    actionError.value = 'Не удалось деактивировать пространство';
  } finally {
    deactivating.value = false;
  }
}
</script>

<template>
  <v-container v-if="space">
    <h1 class="text-h5 mb-4">Настройки: {{ space.name }}</h1>

    <v-alert v-if="actionError" type="error" class="mb-4" closable @click:close="actionError = null">
      {{ actionError }}
    </v-alert>

    <v-card class="mb-4">
      <v-card-title>Основные настройки</v-card-title>
      <v-card-text>
        <v-text-field v-model="name" label="Название" :rules="[(v) => !!v || 'Обязательное поле']" />

        <v-textarea v-model="description" label="Описание" rows="3" class="mt-4" />

        <v-text-field
          :model-value="space.revision"
          label="Версия"
          disabled
          hint="Автоинкремент при каждом коммите правил"
          persistent-hint
          class="mt-4"
        />
      </v-card-text>
    </v-card>

    <v-card class="mb-4">
      <v-card-title>Лимиты новых игр</v-card-title>
      <v-card-text>
        <div class="text-caption text-medium-emphasis mb-4">
          Значения по умолчанию для игр этого пространства. Пустое поле — лимит не задан. Уже созданные игры не
          меняются.
        </div>
        <ClampedNumberField v-model="osPointsLimit" label="ОС" :min="0" nullable hide-details="auto" />
        <div class="d-flex ga-4 mt-3">
          <ClampedNumberField
            v-model="orPointsLimit"
            label="ОР"
            :min="0"
            nullable
            hide-details="auto"
            class="flex-grow-1"
          />
          <ClampedNumberField
            v-model="moneyLimit"
            label="Деньги (гм)"
            :min="0"
            nullable
            hide-details="auto"
            class="flex-grow-1"
          />
        </div>
      </v-card-text>
    </v-card>

    <v-card class="mb-4">
      <v-card-title>Модераторы</v-card-title>
      <v-card-text>
        <div class="text-body-2 text-medium-emphasis">Управление модераторами будет реализовано позже</div>
      </v-card-text>
    </v-card>

    <v-card class="mb-4">
      <v-card-title>Права доступа</v-card-title>
      <v-card-text>
        <v-select
          v-model="publishedRead"
          label="Чтение опубликованных ревизий"
          :items="PUBLISHED_READ_OPTIONS"
          item-title="title"
          item-value="value"
          hide-details
        />
      </v-card-text>
    </v-card>

    <div class="d-flex justify-end ga-2">
      <v-btn
        v-if="canDeactivate"
        variant="text"
        color="error"
        prepend-icon="mdi-cancel"
        class="mr-auto"
        @click="showDeactivateDialog = true"
      >
        Деактивировать
      </v-btn>
      <v-btn variant="text" @click="router.back()">Отмена</v-btn>
      <v-btn color="primary" :loading="saving" @click="save">Сохранить</v-btn>
    </div>

    <v-dialog v-model="showDeactivateDialog" max-width="400">
      <v-card>
        <v-card-title>Деактивировать пространство?</v-card-title>
        <v-card-text> Пространство «{{ space.name }}» будет скрыто из списков, данные сохранятся. </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showDeactivateDialog = false">Отмена</v-btn>
          <v-btn color="error" :loading="deactivating" @click="deactivate">Деактивировать</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
