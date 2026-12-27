<script setup lang="ts">
import type { SiteButtonKey } from '~/utils/siteButtons'

/** The self-assessment tools in one ruled block (for-investors, for-entrepreneurs, the listing introductions). */
const props = withDefaults(defineProps<{ button: SiteButtonKey, focus?: 'investor' | 'entrepreneur' | 'both' }>(), { focus: 'both' })
const tools = computed(() => [
  { key: 'investor', to: '/tools/investor-readiness', n: investorReadiness.questions.length, min: 3 },
  { key: 'project', to: '/tools/project-readiness', n: projectReadiness.questions.length, min: 4 },
].filter((x) => props.focus === 'both' || (props.focus === 'investor' ? x.key === 'investor' : x.key === 'project')))
</script>

<template>
  <section v-if="$btn(button)" :aria-label="$t('footer.tools')">
    <div class="container-x">
      <div class="tb">
        <div>
          <h2 class="section-title">{{ $t('tools.band.title') }}</h2>
          <p class="mt-3 leading-8 text-t2">{{ $t('tools.band.text') }}</p>
        </div>
        <ul role="list">
          <li v-for="x in tools" :key="x.key" class="tb__tool">
            <div class="min-w-0">
              <h3 class="font-display text-xl font-bold text-ink">{{ $t(`tools.${x.key}.title`) }}</h3>
              <p class="mt-1 text-t2">{{ $t(x.n <= 10 ? 'tools.questionsFew' : 'tools.questionsCount', { n: x.n }) }}<i class="sep" aria-hidden="true" />{{ $t('tools.minutes', { n: x.min }) }}<i class="sep" aria-hidden="true" />{{ $t('tools.noSignup') }}</p>
            </div>
            <AppButton :to="x.to" variant="secondary" size="lg">{{ $t('tools.start') }}</AppButton>
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>

<style scoped>
.tb { display: grid; align-items: center; gap: 24px 80px; padding-block: 40px; border-block: 1px solid rgba(var(--fg-rgb), 0.2); }
.tb__tool { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px 28px; }
.tb__tool + .tb__tool { margin-top: 24px; padding-top: 24px; border-top: 1px solid rgba(var(--fg-rgb), 0.14); }
@media (min-width: 1024px) { .tb { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
</style>
