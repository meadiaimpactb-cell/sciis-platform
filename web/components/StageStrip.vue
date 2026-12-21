<script setup lang="ts">
/** The nine published stages of every project, all visible at once (copy from the CMS, home → stages). */
const props = defineProps<{ label: string; items: string[] }>()
// a symbol for each published stage; a list the council rewrites to another length shows its numbers only
const ICONS = ['user', 'shield', 'folder', 'search', 'globe', 'heart', 'lock', 'users', 'chart']
const icons = computed(() => (props.items.length === ICONS.length ? ICONS : []))
</script>

<template>
  <div class="stages">
    <div class="site-wrap stages__inner">
      <h2 class="stages__label">{{ label }}</h2>
      <ol class="stages__list" :style="{ '--n': items.length }">
        <li v-for="(stage, i) in items" :key="i" class="stages__item"><span class="stages__num" aria-hidden="true">{{ i + 1 }}<UiIcon v-if="icons[i]" :name="icons[i]!" /></span>{{ stage }}</li>
      </ol>
    </div>
  </div>
</template>

<style scoped>
.stages { background: var(--bg-footer); }
.stages__inner { padding-block: 32px 36px; }
.site-surface .stages__label { font: 700 var(--fs-desc)/1.6 var(--fd); }
.stages__list { list-style: none; margin: 18px 0 0; padding: 0; display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); }
.stages__num :deep(svg) { width: 20px; height: 20px; color: var(--accent-hi); }
.stages__item {
  position: relative;
  padding-block-start: 16px;
  padding-inline-end: 12px;
  border-top: 2px solid rgba(var(--accent-rgb), 0.45);
  font: 500 var(--fs-small)/1.6 var(--fb);
  color: var(--t2);
}
/* the tick where a stage begins */
.stages__item::before { content: ''; position: absolute; top: -2px; inset-inline-start: 0; width: 2px; height: 12px; background: var(--accent-hi); }
.stages__num { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; font: 600 17px/1.4 var(--fb); color: var(--fg); }
@media (max-width: 1023px) {
  .stages__list { grid-template-columns: repeat(3, minmax(0, 1fr)); row-gap: 20px; }
}
</style>
