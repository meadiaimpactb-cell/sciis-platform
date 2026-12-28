<script setup lang="ts">
/**
 * The middle of the join window: the line under its title and a card for each path — its icon beside its name, what it
 * is for, and where it leads. Drawn by the window itself (JoinChooserModal.vue) and by the preview in the admin editor
 * (JoinWindowEditor.vue), which hands in the words being written.
 */
import { JOIN_CARDS, NO_ICON, joinSurface, type JoinCardKey, type JoinWindowLook } from '~/utils/joinWindow'
import type { SiteButtonKey } from '~/utils/siteButtons'

const props = defineProps<{ look: JoinWindowLook; night: boolean; /** where each card and its second link lead */ to: Record<JoinCardKey, [main: string, more: string]>; say: (key: string) => string; shows: (key: SiteButtonKey) => boolean }>()
defineEmits<{ (e: 'go'): void }>()
const cards = computed(() => props.look.cards.filter((c) => props.shows(JOIN_CARDS[c.key].button)).map((c) => ({ ...c, surface: joinSurface(c.color ?? props.look.colors.card, props.look.colors.accent, props.night) })))
</script>

<template>
  <div class="jw">
    <p v-if="look.intro" class="jw__intro">{{ say('join.sub') }}</p>
    <ul class="jw__cards" role="list" :style="{ '--n': cards.length }">
      <li v-for="c in cards" :key="c.key" class="jw__card" data-part="cards" :data-card="c.key" v-bind="c.surface">
        <div class="jw__head">
          <span v-if="c.icon !== NO_ICON" class="tile tile-sm tile-teal" aria-hidden="true"><UiIcon :name="c.icon" /></span>
          <h3 class="jw__name"><NuxtLink :to="to[c.key][0]" class="jw__main" @click="$emit('go')">{{ say(`join.${c.key}.title`) }}</NuxtLink></h3>
        </div>
        <p class="jw__text">{{ say(`join.${c.key}.text`) }}</p>
        <span class="jw__cta" aria-hidden="true">{{ say(`join.${c.key}.cta`) }}</span>
        <NuxtLink v-if="shows(JOIN_CARDS[c.key].more)" :to="to[c.key][1]" class="jw__more kbd-focus" @click="$emit('go')">{{ say(`join.${c.key}.alt`) }}</NuxtLink>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.jw { container-type: inline-size; }
.jw__intro { margin: 0 0 16px; font-size: 0.9375rem; line-height: 1.8; color: rgb(var(--c-muted)); }
.jw__cards { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 0; list-style: none; }
.jw__card { position: relative; display: flex; flex-direction: column; align-items: flex-start; padding: 18px; border: 1px solid rgb(var(--c-border)); border-radius: 18px; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); transition: border-color 0.18s ease; }
.jw__card:hover { border-color: rgb(var(--c-teal-700)); }
.jw__card:has(.jw__main:focus-visible) { outline: 2px solid rgb(var(--c-teal-700)); outline-offset: 2px; }
.jw__head { display: flex; align-items: center; gap: 12px; min-height: 36px; width: 100%; }
.jw__name { min-width: 0; font: 700 1.0625rem/1.5 var(--fd); color: rgb(var(--c-ink)); }
.jw__main { outline: none; }
/* the whole card opens its path */
.jw__main::after { content: ''; position: absolute; inset: 0; border-radius: inherit; }
.jw__text { flex: 1; margin: 12px 0 16px; font-size: 0.875rem; line-height: 1.8; color: rgb(var(--c-muted)); }
.jw__cta { border-bottom: 1px solid rgb(var(--c-teal-700) / 0.45); font-size: 0.9375rem; font-weight: 600; line-height: 1.8; color: rgb(var(--c-teal-700)); }
.jw__card:hover .jw__cta { border-color: currentColor; }
.jw__more { position: relative; z-index: 1; display: inline-flex; align-items: center; min-height: 44px; margin-bottom: -10px; border-radius: 6px; font-size: 0.8125rem; color: rgb(var(--c-muted)); text-underline-offset: 4px; }
.jw__more:hover { color: rgb(var(--c-ink)); text-decoration: underline; }
@container (min-width: 580px) {
  .jw__cards { grid-template-columns: repeat(var(--n), minmax(0, 1fr)); }
}
@media (prefers-reduced-motion: reduce) { .jw__card { transition: none; } }
</style>
