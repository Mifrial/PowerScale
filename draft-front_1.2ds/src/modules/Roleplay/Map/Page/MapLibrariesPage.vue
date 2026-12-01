<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { debounce } from '@/modules/Core/UI/Utils/debounce';
import { useCurrentUser } from '@/modules/Core/User/init';
import { useMapLibraries } from '@/modules/Roleplay/Map/Composables/useMapLibraries';
import type { MapLibraryCatalogItem } from '@/modules/Roleplay/Map/Dto/MapLibraryCatalogItem';

const router = useRouter();
const { currentUser } = useCurrentUser();
const { items, page, pageCount, loading, error, load, setPage, setSearch } = useMapLibraries();
const search = ref('');
const applySearch = debounce((value: string) => setSearch(value), 300);

/** Открывает библиотеку или возвращает в свою. */
function openLibrary(item: MapLibraryCatalogItem): void {
  void router.push(
    item.ownerId === currentUser.value?.id
      ? { name: 'Maps' }
      : { name: 'MapLibrary', params: { ownerId: item.ownerId } },
  );
}

/** Обновляет поиск с задержкой. */
function onSearch(value: string): void {
  search.value = value;
  applySearch(value);
}

onMounted(load);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="router.push({ name: 'Maps' })">
        Моя библиотека
      </v-btn>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="load">Обновить</v-btn>
    </Teleport>

    <v-card>
      <v-card-title>Библиотеки карт</v-card-title>
      <v-card-text>
        <v-text-field
          :model-value="search"
          label="Поиск библиотек"
          prepend-inner-icon="mdi-magnify"
          clearable
          density="comfortable"
          class="mb-3"
          @update:model-value="onSearch"
        />

        <v-alert v-if="error" type="error" variant="tonal" class="mb-3">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
          </template>
        </v-alert>

        <v-row>
          <v-col v-for="item in items" :key="item.ownerId" cols="12" md="6">
            <v-card variant="tonal" class="h-100" @click="openLibrary(item)">
              <v-card-title class="text-body-1">{{ item.name }}</v-card-title>
              <v-card-subtitle>{{ item.ownerName }} · карт: {{ item.mapCount }}</v-card-subtitle>
              <v-card-text>
                <div class="text-body-2">{{ item.description || 'Без описания' }}</div>
              </v-card-text>
              <v-card-actions>
                <v-spacer />
                <v-btn variant="text" size="small" @click.stop="openLibrary(item)">Открыть</v-btn>
              </v-card-actions>
            </v-card>
          </v-col>
          <v-col v-if="!loading && items.length === 0" cols="12">
            <div class="text-center text-medium-emphasis py-6">Публичных библиотек пока нет</div>
          </v-col>
        </v-row>

        <div class="d-flex justify-center mt-4">
          <v-pagination
            v-model="page"
            :length="pageCount"
            :total-visible="7"
            density="comfortable"
            @update:model-value="setPage($event)"
          />
        </div>
      </v-card-text>
    </v-card>
  </v-container>
</template>
