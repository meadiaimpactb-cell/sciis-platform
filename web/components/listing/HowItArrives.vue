<script setup lang="ts">
/** «كيف تصلك الفرصة» — the three gates an opportunity passes before an investor reads it in full. */
const steps = ['evaluation', 'nomination', 'consent'] as const
</script>

<template>
  <section class="border-t border-border pt-12">
    <h2 class="section-title">{{ $t('directory.how.title') }}</h2>
    <ol class="steps steps--row mt-8">
      <li v-for="(s, i) in steps" :key="s"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h3>{{ $t(`directory.how.${s}.title`) }}</h3><p>{{ $t(`directory.how.${s}.text`) }}</p></li>
    </ol>
  </section>
</template>
