<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

const { t } = useI18n()
const route = useRoute()
</script>

<template>
  <h2 class="font-titre text-3xl">{{ t(`nav.${String(route.name)}`) }}</h2>
  <p class="text-sm text-kaolin/80 mt-1">{{ t('soon') }}</p>
</template>
