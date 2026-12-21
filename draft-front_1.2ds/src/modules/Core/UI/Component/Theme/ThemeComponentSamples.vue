<script setup lang="ts">
import { ref } from 'vue';
import type { DataTableSortItem } from 'vuetify';

const dialog = ref(false);
const coloredDialog = ref(false);
const snackbar = ref(false);

const dataTableHeaders = [
  { title: 'Имя', key: 'name' },
  { title: 'Значение', key: 'value' },
];
const dataTableItems = [
  { name: 'Альфа', value: 1 },
  { name: 'Бета', value: 2 },
];
const dataTableSort: readonly DataTableSortItem[] = [{ key: 'name', order: 'asc' }];
</script>

<template>
  <div class="samples">
    <section class="samples__section">
      <h3 class="samples__title">Границы и border-opacity</h3>
      <v-row dense>
        <v-col cols="12" md="6">
          <v-card border class="pa-4">Карточка с border</v-card>
        </v-col>
        <v-col cols="12" md="6">
          <v-sheet border class="pa-4">Sheet с border</v-sheet>
        </v-col>
        <v-col cols="12" md="6">
          <v-text-field label="Поле ввода" placeholder="Граница поля" />
        </v-col>
        <v-col cols="12" md="6">
          <div class="border rounded pa-3">Утилита .border</div>
        </v-col>
        <v-col cols="12">
          <v-table density="compact">
            <thead>
              <tr>
                <th>Шапка A</th>
                <th>Шапка B</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>Строка 1</td>
                <td>Значение</td>
              </tr>
              <tr>
                <td>Строка 2</td>
                <td>Значение</td>
              </tr>
            </tbody>
          </v-table>
        </v-col>
        <v-col cols="12">
          <v-divider />
        </v-col>
      </v-row>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Тени и elevation</h3>
      <div class="samples__row">
        <v-card elevation="0" class="pa-4">elevation 0</v-card>
        <v-card elevation="4" class="pa-4">elevation 4</v-card>
        <v-card elevation="8" class="pa-4">elevation 8</v-card>
      </div>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Overlay/scrim, surface-raised, меню и диалоги</h3>
      <div class="samples__row">
        <v-menu>
          <template #activator="{ props }">
            <v-btn v-bind="props" variant="outlined">Меню (surface-raised)</v-btn>
          </template>
          <v-list>
            <v-list-item title="Пункт меню" subtitle="поверхность surface-raised" />
            <v-list-item title="Второй пункт" />
          </v-list>
        </v-menu>
        <v-menu>
          <template #activator="{ props }">
            <v-btn v-bind="props" color="primary">Цветное меню</v-btn>
          </template>
          <v-list color="primary">
            <v-list-item title="Цветная поверхность" />
          </v-list>
        </v-menu>
        <v-btn variant="outlined" @click="dialog = true">Диалог (surface-raised)</v-btn>
        <v-btn color="secondary" @click="coloredDialog = true">Цветной диалог</v-btn>
      </div>
      <v-dialog v-model="dialog" max-width="420">
        <v-card title="Диалог">
          <v-card-text>Поверхность диалога приподнята над страницей, scrim виден за ним.</v-card-text>
          <v-card-actions>
            <v-btn @click="dialog = false">Закрыть</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
      <v-dialog v-model="coloredDialog" max-width="420">
        <v-card color="secondary">
          <v-card-title>Цветной диалог</v-card-title>
          <v-card-text>Цветная поверхность сохраняет bg-класс.</v-card-text>
          <v-card-actions>
            <v-btn @click="coloredDialog = false">Закрыть</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Кнопки и обратная связь</h3>
      <div class="samples__row">
        <v-btn>Elevated</v-btn>
        <v-btn variant="flat" color="primary">Flat</v-btn>
        <v-btn variant="tonal">Tonal</v-btn>
        <v-btn variant="outlined">Outlined</v-btn>
        <v-btn variant="text">Text</v-btn>
        <v-btn variant="plain">Plain</v-btn>
        <v-btn color="secondary">Secondary</v-btn>
        <v-btn color="error">Error</v-btn>
        <v-btn disabled>Disabled</v-btn>
      </div>
      <div class="samples__column">
        <v-alert type="error" variant="tonal">Ошибка</v-alert>
        <v-alert type="warning" variant="tonal">Предупреждение</v-alert>
        <v-alert type="success" variant="tonal">Успех</v-alert>
        <v-alert type="info" variant="tonal">Информация</v-alert>
      </div>
      <div class="samples__row">
        <v-chip>Чип</v-chip>
        <v-chip color="primary">Primary</v-chip>
        <v-chip color="secondary" variant="outlined">Secondary</v-chip>
        <v-chip color="success">Success</v-chip>
      </div>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Навигация и списки</h3>
      <v-tabs>
        <v-tab>Вкладка 1</v-tab>
        <v-tab>Вкладка 2</v-tab>
        <v-tab>Вкладка 3</v-tab>
      </v-tabs>
      <v-tabs inset class="mt-2">
        <v-tab>Inset 1</v-tab>
        <v-tab>Inset 2</v-tab>
      </v-tabs>
      <v-list>
        <v-list-item title="Элемент списка" subtitle="Подпись" prepend-icon="mdi-account" />
        <v-list-item title="Второй элемент" prepend-icon="mdi-palette" />
      </v-list>
      <v-expansion-panels>
        <v-expansion-panel title="Раскрываемая панель" text="Содержимое панели." />
        <v-expansion-panel title="Ещё одна" text="Ещё содержимое." />
      </v-expansion-panels>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Индикаторы и данные</h3>
      <div class="samples__row samples__row--center">
        <v-progress-circular indeterminate />
        <v-progress-circular :model-value="65" />
      </div>
      <v-progress-linear :model-value="55" />
      <v-progress-linear indeterminate class="mt-2" />
      <v-skeleton-loader type="article" class="mt-2" />
      <v-pagination :length="5" :total-visible="5" class="mt-2" />
      <v-data-table
        :headers="dataTableHeaders"
        :items="dataTableItems"
        density="compact"
        class="mt-2"
        :sort-by="dataTableSort"
      />
      <v-timeline density="compact" class="mt-2">
        <v-timeline-item dot-color="primary" size="small">Событие 1</v-timeline-item>
        <v-timeline-item dot-color="secondary" size="small">Событие 2</v-timeline-item>
      </v-timeline>
    </section>

    <section class="samples__section">
      <h3 class="samples__title">Иконки, изображения, прочее</h3>
      <div class="samples__row">
        <div class="samples__icon-box bg-primary text-on-primary"><v-icon>mdi-palette</v-icon></div>
        <div class="samples__icon-box bg-secondary text-on-secondary"><v-icon>mdi-account</v-icon></div>
        <div class="samples__icon-box bg-error text-on-error"><v-icon>mdi-alert</v-icon></div>
        <div class="samples__icon-box bg-warning text-on-warning"><v-icon>mdi-alert</v-icon></div>
        <div class="samples__icon-box bg-success text-on-success"><v-icon>mdi-check</v-icon></div>
        <div class="samples__icon-box bg-info text-on-info"><v-icon>mdi-information</v-icon></div>
        <div class="samples__icon-box bg-surface-inverse text-on-surface-inverse">
          <v-icon>mdi-invert-colors</v-icon>
        </div>
      </div>
      <div class="samples__row samples__row--center">
        <v-avatar color="surface-variant" size="40"><v-icon>mdi-account</v-icon></v-avatar>
        <v-avatar color="primary" size="40"><span>АБ</span></v-avatar>
        <v-badge content="5" color="error"><v-icon size="24">mdi-bell</v-icon></v-badge>
        <v-tooltip text="Подсказка">
          <template #activator="{ props }">
            <v-btn v-bind="props" variant="outlined">Tooltip</v-btn>
          </template>
        </v-tooltip>
        <v-btn variant="outlined" @click="snackbar = true">Snackbar</v-btn>
      </div>
      <v-snackbar v-model="snackbar">Пример snackbar</v-snackbar>
    </section>
  </div>
</template>

<style scoped>
.samples {
  display: flex;
  flex-direction: column;
  gap: 24px;
}
.samples__section {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.samples__title {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.95rem;
  font-weight: 600;
}
.samples__row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 12px;
}
.samples__row--center {
  align-items: center;
}
.samples__column {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.samples__icon-box {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  border-radius: 8px;
}
</style>
