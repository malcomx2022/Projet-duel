<script setup lang="ts">
// ?no-inline : un <use> ne peut pas pointer dans une image inlinée en data:, il lui faut un vrai fichier.
import sprite from '../../../design/icones.svg?no-inline'

/** nom : identifiant de design/icones.svg sans le préfixe « i- » (cauri, recade, case…). */
defineProps<{ nom: string }>()
</script>

<template>
  <svg aria-hidden="true"><use :href="`${sprite}#i-${nom}`" /></svg>
</template>
