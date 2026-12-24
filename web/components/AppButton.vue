<script setup lang="ts">
/**
 * Action button (pills, flat). Variants: primary (teal, the main action of a view) · secondary (outlined) · ghost · link ·
 * danger · outline (accent outline) · light (solid contrast fill: navy on light, white on dark). `accent`, `dark` and
 * `line` are aliases of primary / light / secondary for older call sites. 44 px high by default, a press on click.
 */
const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'accent' | 'secondary' | 'ghost' | 'danger' | 'dark' | 'outline' | 'link' | 'light' | 'line'
    size?: 'sm' | 'md' | 'lg'
    to?: string | Record<string, unknown>
    href?: string
    type?: 'button' | 'submit' | 'reset'
    loading?: boolean
    disabled?: boolean
    block?: boolean
    icon?: boolean
  }>(),
  { variant: 'primary', size: 'md', type: 'button', loading: false, disabled: false, block: false, icon: false },
)

const classes = computed(() => {
  const base = 'inline-flex items-center justify-center gap-2 font-semibold rounded-full border transition duration-150 ease-out select-none whitespace-nowrap active:translate-y-px focus-visible:ring-2 focus-visible:ring-accent-text focus-visible:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed'
  const sizes = {
    sm: props.icon ? 'h-9 w-9 text-sm' : 'h-9 px-4 text-[0.875rem]',
    md: props.icon ? 'h-11 w-11' : 'h-11 px-5 text-sm',
    lg: props.icon ? 'h-[3.25rem] w-[3.25rem]' : 'h-[3.25rem] px-7 text-base',
  }
  const solid = 'border-transparent bg-[var(--btn2-bg)] text-[var(--btn2-fg)] hover:bg-[var(--btn2-hover)]'
  const outlined = 'bg-surface/0 text-ink border-ink/25 hover:bg-ink/[0.06] hover:border-ink/40'
  const teal = 'border-transparent bg-grad-teal text-on-accent hover:brightness-105'
  const variants = {
    primary: teal,
    accent: teal,
    secondary: outlined,
    line: outlined,
    outline: 'bg-transparent text-accent-text border-accent-text/50 hover:bg-accent/10 hover:border-accent-text',
    ghost: 'border-transparent bg-transparent text-ink hover:bg-ink/[0.07]',
    danger: 'border-transparent bg-danger text-on-status hover:bg-danger/90',
    light: solid,
    dark: solid,
    link: 'border-transparent bg-transparent text-accent-text hover:text-ink hover:underline underline-offset-4 !px-1 !h-auto !rounded active:translate-y-0 relative after:absolute after:inset-x-0 after:-inset-y-2 after:content-[""]',
  }
  return [base, sizes[props.size], variants[props.variant], props.block ? 'w-full' : ''].join(' ')
})
const localePath = useLocalePath()
const resolvedTo = computed(() => (typeof props.to === 'string' ? localePath(props.to) : props.to))
</script>

<template>
  <NuxtLink v-if="to && !disabled" :to="resolvedTo" :class="classes">
    <slot />
  </NuxtLink>
  <a v-else-if="href" :href="href" :class="classes" target="_blank" rel="noopener">
    <slot />
  </a>
  <button v-else :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading">
    <svg v-if="loading" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25" />
      <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" class="opacity-90" />
    </svg>
    <slot />
  </button>
</template>
