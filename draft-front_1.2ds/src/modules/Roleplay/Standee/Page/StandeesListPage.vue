<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import SmartGrid from '@/modules/Core/UI/Component/Grid/SmartGrid.vue';
import { useStandeeList } from '@/modules/Roleplay/Standee/Composables/useStandeeList';
import { columns } from '@/modules/Roleplay/Standee/Constant/Grid/standees/columns';
import { filterFields } from '@/modules/Roleplay/Standee/Constant/Grid/standees/filterFields';

const { currentUser } = useCurrentUser();
const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['standee.create']));
const {
  loading,
  error,
  load,
  goCreate,
  onRowAction,
  sort,
  pagination,
  filters,
  rows,
  total,
  onSortChange,
  onPaginationChange,
  onFilterChange,
} = useStandeeList();

onMounted(load);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn v-if="canCreate" variant="tonal" color="primary" size="small" prepend-icon="mdi-plus" @click="goCreate">
        Создать
      </v-btn>
    </Teleport>

    <p class="text-body-2 text-medium-emphasis mb-4">
      Набор — пять обязательных кадров, до трёх зеркальных и общая геометрия. Код набора не меняется: набор снимают с
      выбора или отключают, но не удаляют.
    </p>

    <FilterBar
      :fields="filterFields"
      :model-value="filters"
      settings-key="standees"
      @update:model-value="onFilterChange"
    />

    <v-alert v-if="error" type="error" class="mt-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>

    <SmartGrid
      class="mt-4"
      grid-id="standees-list"
      :columns="columns"
      :rows="rows"
      :pagination="pagination"
      :total="total"
      :sort="sort"
      :loading="loading"
      :row-menu="[{ action: 'view-profile', label: 'Открыть редактор', icon: 'mdi-pencil-outline' }]"
      @update:sort="onSortChange"
      @update:pagination="onPaginationChange"
      @row-action="onRowAction"
    />
  </v-container>
</template>
