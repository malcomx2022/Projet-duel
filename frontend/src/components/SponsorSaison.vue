<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { SeasonSponsor } from '../stores/session'

// Emplacement du sponsor de la saison (lot 8) : accueil et classement des villes.
// Le serveur compte l'affichage quand il sert le logo : rien à compter ni à signaler ici.
const props = defineProps<{ sponsor: SeasonSponsor | null | undefined; compact?: boolean }>()

const { t } = useI18n()
// Logo qui ne charge pas : on le retire, le nom reste.
const broken = ref(false)
watch(() => props.sponsor?.logo_url, () => (broken.value = false))
</script>

<template>
  <div
    v-if="sponsor"
    class="mt-4 border-2 border-dashed border-kaolin/35 rounded-2xl text-center flex items-center justify-center"
    :class="compact ? 'px-3 py-2 gap-x-3 gap-y-1 flex-wrap' : 'p-4 gap-2 flex-col'"
    data-testid="sponsor"
  >
    <p class="text-xs text-kaolin/60">{{ t('sponsor.offeredBy') }}</p>
    <!-- Fond clair : un logo sombre resterait illisible sur le fond du jeu. Dimensions fixées : la page ne saute pas. -->
    <img
      v-if="sponsor.logo_url && !broken"
      :src="sponsor.logo_url"
      :alt="sponsor.name"
      :width="compact ? 72 : 120"
      :height="compact ? 24 : 40"
      loading="lazy"
      decoding="async"
      class="flex-none object-contain bg-kaolin rounded-md p-1 box-content"
      :class="compact ? 'h-6 w-18' : 'h-10 w-30'"
      @error="broken = true"
    />
    <!-- Le logo porte déjà le nom (alt) : le texte n'est lu que sans logo, pour ne pas l'annoncer deux fois. -->
    <p class="font-titre text-sm text-kaolin/80" :aria-hidden="sponsor.logo_url && !broken ? 'true' : undefined">{{ sponsor.name }}</p>
  </div>
</template>
