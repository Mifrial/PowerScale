<script setup lang="ts">
import { computed } from 'vue';
import type { PermissionAction } from '@/modules/Core/User/Interface/PermissionAction';
import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';
import { getPermissionCategories } from '@/modules/Core/User/init';
import { PermissionKeyService } from '@/modules/Core/User/Service/PermissionKeyService';

const props = defineProps<{
  modelValue: string[];
  disabled?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: string[]];
}>();

const permissionKeyService = new PermissionKeyService();
const categories: PermissionCategory[] = getPermissionCategories();

const allActions = computed(() => permissionKeyService.buildColumns(categories));

const rows = computed(() =>
  categories.map((category) => ({
    category,
    cells: allActions.value.map((column) => ({
      column,
      action: permissionKeyService.findAction(category, column.key),
    })),
  })),
);

function isChecked(category: PermissionCategory, action: PermissionAction): boolean {
  return props.modelValue.includes(permissionKeyService.getPermissionKey(category, action));
}

function toggle(category: PermissionCategory, action: PermissionAction, value: boolean | null): void {
  const key = permissionKeyService.getPermissionKey(category, action);
  const newPermissions = value
    ? [...props.modelValue.filter((permission) => permission !== key), key]
    : props.modelValue.filter((permission) => permission !== key);
  emit('update:modelValue', newPermissions);
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-text class="pa-0">
      <v-table density="compact">
        <thead>
          <tr>
            <th class="text-left">Категория</th>
            <th v-for="column in allActions" :key="column.key" class="text-center">
              {{ column.label }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.category.key">
            <td class="font-weight-medium">{{ row.category.label }}</td>
            <td v-for="cell in row.cells" :key="cell.column.key" class="text-center">
              <v-checkbox
                v-if="cell.action !== null"
                :model-value="isChecked(row.category, cell.action)"
                :disabled="disabled"
                density="compact"
                hide-details
                class="d-flex justify-center"
                @update:model-value="toggle(row.category, cell.action, $event)"
              />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.v-table {
  --v-table-header-height: 48px;
}
:deep(th) {
  font-size: 0.85rem;
  font-weight: 500;
  white-space: nowrap;
}
:deep(td) {
  height: 48px;
}
</style>
