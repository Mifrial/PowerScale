<script setup lang="ts">
// Образец намеренно без телепортируемых компонентов (dialog/menu/snackbar/tooltip):
// внутри локального v-theme-provider они потеряли бы тему черновика.
</script>

<template>
  <div class="preview-sample">
    <section class="preview-sample__section">
      <h3 class="preview-sample__title">Текст и поверхности</h3>
      <v-card border class="pa-3">
        <v-card-title class="text-body-1">Заголовок карточки</v-card-title>
        <v-card-text class="text-body-2">
          Обычный текст на поверхности,
          <span class="text-medium-emphasis">вторичный текст</span>
          и
          <span class="text-primary">акцент</span>
          .
        </v-card-text>
      </v-card>
    </section>

    <section class="preview-sample__section">
      <h3 class="preview-sample__title">Кнопки</h3>
      <div class="preview-sample__row">
        <v-btn color="primary" variant="flat">Flat</v-btn>
        <v-btn color="primary" variant="tonal">Tonal</v-btn>
        <v-btn color="primary" variant="outlined">Outlined</v-btn>
        <v-btn color="primary" variant="text">Text</v-btn>
        <v-btn color="primary" disabled>Disabled</v-btn>
      </div>
    </section>

    <section class="preview-sample__section">
      <h3 class="preview-sample__title">Обратная связь</h3>
      <v-alert type="error" variant="tonal" density="compact">Ошибка</v-alert>
      <v-alert type="warning" variant="tonal" density="compact">Предупреждение</v-alert>
      <v-alert type="success" variant="tonal" density="compact">Успех</v-alert>
      <v-alert type="info" variant="tonal" density="compact">Информация</v-alert>
      <div class="preview-sample__row">
        <v-chip color="primary">Primary</v-chip>
        <v-chip color="secondary" variant="outlined">Secondary</v-chip>
        <v-chip>Обычный чип</v-chip>
      </div>
    </section>

    <section class="preview-sample__section">
      <h3 class="preview-sample__title">Поля и навигация</h3>
      <v-text-field label="Поле ввода" placeholder="Подсказка" density="compact" hide-details />
      <v-tabs density="compact">
        <v-tab>Одна</v-tab>
        <v-tab>Две</v-tab>
      </v-tabs>
      <v-list density="compact">
        <v-list-item title="Пункт списка" subtitle="Подпись" />
        <v-list-item title="Второй пункт" />
      </v-list>
    </section>

    <section class="preview-sample__section">
      <h3 class="preview-sample__title">Данные и индикаторы</h3>
      <v-table density="compact">
        <thead>
          <tr>
            <th>Токен</th>
            <th>Значение</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td>primary</td>
            <td>Акцент</td>
          </tr>
          <tr>
            <td>surface</td>
            <td>Поверхность</td>
          </tr>
        </tbody>
      </v-table>
      <v-progress-linear :model-value="60" />
      <v-divider />
      <div class="preview-sample__row preview-sample__row--center">
        <v-badge content="3" color="error">
          <v-icon>mdi-bell</v-icon>
        </v-badge>
        <v-icon color="primary">mdi-palette</v-icon>
        <v-icon color="secondary">mdi-account</v-icon>
        <v-icon color="surface-inverse">mdi-invert-colors</v-icon>
      </div>
    </section>
  </div>
</template>

<style scoped>
.preview-sample {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.preview-sample__section {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.preview-sample__title {
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.9rem;
  font-weight: 600;
}
.preview-sample__row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px;
}
.preview-sample__row--center {
  align-items: center;
}
</style>
