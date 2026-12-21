<script setup lang="ts">
/** Questions and answers as one ruled list; one answer open at a time. */
defineProps<{ items: { id: number; question: string; answer: string }[] }>()
const open = ref<number | null>(null)
</script>

<template>
  <div class="qa">
    <div v-for="f in items" :key="f.id">
      <button type="button" class="kbd-focus" :aria-expanded="open === f.id" @click="open = open === f.id ? null : f.id">
        {{ f.question }}
        <svg class="h-4 w-4 shrink-0 text-muted transition-transform" :class="open === f.id && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
      </button>
      <p v-show="open === f.id">{{ f.answer }}</p>
    </div>
  </div>
</template>
