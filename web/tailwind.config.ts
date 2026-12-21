import type { Config } from 'tailwindcss'

// SCII identity. Every themed colour reads an RGB-channel variable from assets/css/tokens.css (`tok()`), so the
// light pages, the night pages and a visitor's own theme swap them without per-class `dark:` edits, and opacity modifiers like
// `text-muted/70` keep working. The v3 names (bg0, bg1, fg, t2, t3, line, accent …) and the older semantic names
// (bg, surface, ink, text, muted, border, navy, blue …) read the same tokens. Contrast pairs are listed in tokens.css.
const tok = (name: string) => `rgb(var(--c-${name}) / <alpha-value>)`

export default <Partial<Config>>{
  content: [
    './components/**/*.{vue,ts}',
    './layouts/**/*.vue',
    './pages/**/*.vue',
    './plugins/**/*.ts',
    './composables/**/*.ts',
    './utils/**/*.ts',
    './app.vue',
    './error.vue',
  ],
  theme: {
    screens: {
      sm: '640px', // phones below
      md: '768px',
      lg: '1024px', // tablet ≤1024
      xl: '1280px',
      '2xl': '1536px',
    },
    extend: {
      colors: {
        // v3 names
        bg0: tok('bg'),
        bg1: tok('surface'),
        deep: tok('deep'),
        field: tok('field'),
        fg: tok('ink'),
        t2: tok('text'),
        t3: tok('muted'),
        line: tok('border'),
        accent: { DEFAULT: '#58B0A8', text: tok('teal-700'), hi: tok('accent-hi') },
        'on-accent': '#07102A',
        'on-status': tok('on-status'),
        overlay: tok('overlay'),
        glass: 'rgb(var(--c-ink) / 0.06)',
        // semantic names used across the app (same tokens)
        ink: tok('ink'),
        bg: tok('bg'),
        surface: tok('surface'),
        text: tok('text'),
        muted: tok('muted'),
        border: tok('border'),
        // navy as text / line / small marks = brand emphasis (navy on light, accent text on dark); the numbered
        // dark shades stay the fixed logo colours.
        navy: {
          DEFAULT: tok('link'),
          950: '#0E1330',
          900: '#121A3F',
          800: '#1B2555',
          700: tok('link'),
          600: tok('link'),
          100: tok('navy-100'),
          50: tok('navy-50'),
        },
        teal: {
          DEFAULT: '#58B0A8',
          700: tok('teal-700'),
          600: '#3F9A8F',
          500: '#58B0A8',
          400: tok('accent-hi'),
          100: tok('teal-100'),
          50: tok('teal-50'),
          hover: tok('accent-hi'),
          soft: tok('teal-100'),
          text: tok('teal-700'),
        },
        // Legacy alias: "blue" = brand emphasis (as navy).
        blue: {
          DEFAULT: tok('link'),
          hover: tok('link'),
          soft: tok('navy-100'),
        },
        // v4 warm accent (tokens.css --sand): highlights and step numbers; `text-sand-text` for readable text
        sand: { DEFAULT: tok('sand'), text: tok('sand-text') },
        // v5 — extra hues for icon tiles and charts (tokens.css)
        violet: tok('violet'),
        sky: tok('sky'),
        rose: tok('rose'),
        indigo: tok('indigo'),
        success: tok('ok'),
        warning: tok('warn'),
        danger: tok('bad'),
        info: tok('link'),
      },
      // focus-ring offsets take the card colour of the active theme instead of white
      ringOffsetColor: { DEFAULT: 'rgb(var(--c-surface))' },
      fontFamily: {
        // IBM Plex Sans Arabic for text, Almarai for headings (tokens.css → --fb / --fd)
        sans: ['"IBM Plex Sans Arabic"', 'Segoe UI', 'Tahoma', 'Arial', 'sans-serif'],
        display: ['var(--fd)'],
      },
      // Type scale of the council specification (tokens.css --fs-*): H1 48–56 · H2 32 · H3 22 · body 16 · small 14 ·
      // caption 12.5; 1.7 line height for text, 1.3–1.4 for headings. Every `text-*` utility maps onto one of these steps.
      fontSize: {
        '2xs': ['0.78125rem', { lineHeight: '1.25rem' }], // 12.5 — captions, dense meta
        xs: ['0.84375rem', { lineHeight: '1.4rem' }], // 13.5 — small text
        sm: ['0.9375rem', { lineHeight: '1.6rem' }], // 15 — body
        base: ['0.9375rem', { lineHeight: '1.65rem' }], // 15
        lg: ['1.0625rem', { lineHeight: '1.8rem' }], // 17 — lead
        xl: ['1.125rem', { lineHeight: '1.75rem' }], // 18 — H3, card titles
        '2xl': ['1.3125rem', { lineHeight: '1.95rem' }], // 21 — section titles in the portals
        '3xl': ['1.6875rem', { lineHeight: '2.4rem' }], // 27 — H2, key figures
        '4xl': ['2.125rem', { lineHeight: '2.9rem' }], // 34 — page titles
        '5xl': ['2.625rem', { lineHeight: '3.6rem' }], // 42 — H1
      },
      borderRadius: {
        xl: 'var(--radius-xl)',
        '2xl': 'var(--radius-2xl)',
      },
      boxShadow: {
        card: 'var(--shadow-card)',
        pop: 'var(--shadow-pop)',
        lift: 'var(--shadow-lift)',
      },
      backgroundImage: {
        'gradient-brand': 'var(--gradient-brand)',
        'grad-navy': 'var(--grad-navy)',
        'grad-banner': 'var(--grad-banner)',
        'grad-teal': 'var(--grad-teal)',
      },
      maxWidth: {
        '8xl': '88rem',
      },
      keyframes: {
        float: { '0%, 100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-8px)' } },
        'fade-up': { '0%': { opacity: '0', transform: 'translateY(12px)' }, '100%': { opacity: '1', transform: 'translateY(0)' } },
        shimmer: { '100%': { transform: 'translateX(100%)' } },
        'pop-in': { '0%': { opacity: '0', transform: 'scale(.96)' }, '100%': { opacity: '1', transform: 'scale(1)' } },
      },
      animation: {
        float: 'float 6s ease-in-out infinite',
        'float-slow': 'float 9s ease-in-out infinite',
        'fade-up': 'fade-up 0.6s ease-out both',
        'fade-up-fast': 'fade-up 0.35s ease-out both',
        'pop-in': 'pop-in 0.2s ease-out both',
      },
    },
  },
  plugins: [],
}
