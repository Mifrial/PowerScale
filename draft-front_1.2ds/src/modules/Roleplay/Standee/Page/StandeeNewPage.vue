<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useStandeeAdminStore } from '@/modules/Roleplay/Standee/Store/standeeAdmin';

const router = useRouter();
const store = useStandeeAdminStore();

const code = ref('');
const title = ref('');
const saving = ref(false);
const error = ref<string | null>(null);

async function create(): Promise<void> {
  error.value = null;
  if (!/^[a-z][a-z0-9-]{0,63}$/.test(code.value.trim().toLowerCase())) {
    error.value = 'Код: латиница, цифры и дефис; начинается с буквы';

    return;
  }
  if (title.value.trim() === '') {
    error.value = 'Название обязательно';

    return;
  }

  saving.value = true;
  try {
    const pack = await store.createPack({ code: code.value.trim(), title: title.value.trim() });
    await router.push(`/admin/standees/${pack.id}/edit`);
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Не удалось создать набор';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-container>
    <h1 class="text-h5 mb-4">Новый набор моделек</h1>

    <v-alert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</v-alert>

    <v-card>
      <v-card-text>
        <v-text-field
          v-model="code"
          label="Код"
          hint="Стабильный идентификатор, например dragonborn. После создания не меняется."
          persistent-hint
          :rules="[(v) => /^[a-z][a-z0-9-]{0,63}$/.test(v) || 'Латиница, цифры и дефис']"
        />
        <v-text-field
          v-model="title"
          label="Название"
          class="mt-4"
          hint="Как набор называется в выборе внешности"
          persistent-hint
        />
        <v-alert type="info" variant="tonal" density="compact" class="mt-4">
          После создания откроется редактор: пять обязательных кадров, до трёх зеркальных, геометрия холста, превью и
          публикация. Набор создаётся неактивным, пока нет всех пяти обязательных видов.
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="router.push('/admin/standees')">Отмена</v-btn>
        <v-btn color="primary" :loading="saving" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-container>
</template>
