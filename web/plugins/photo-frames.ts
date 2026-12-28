// CMS — the frame round the site's photographs (admin → content → «براويز الصور», utils/photoFrames.ts). The choice is
// written on <html> (data-frame, data-frame-cards, data-frame-still), where assets/css/theme-site.css reads it. The
// server (and the static prerender) reads it once and hands it over in the payload. A static page learns of a later
// choice from /site-state.js before it draws (build/siteState.ts): the browser starts from that one, and an open page
// follows when the file changes (plugins/static-refresh.ts calls `$photoFrames.set` / `.refresh`).
import type { PublicPage } from '~/types/api'
import { frameAttrs, frameOf, type PhotoFrame } from '~/utils/photoFrames'

export default defineNuxtPlugin({
  name: 'photo-frames',
  async setup() {
    const api = useApi()
    const frame = useState<PhotoFrame | null>('photo-frames', () => null)
    const read = () => api.get<{ data: PublicPage }>('/public/pages/photo-frames')
      .then((r) => frameOf(r.data?.meta?.frame))
      // never saved: the frame the site starts with; the API out of reach: keep what is known
      .catch((e: { status?: number, statusCode?: number }) => ((e?.status ?? e?.statusCode) === 404 ? frameOf(null) : frame.value))
    const set = (next: PhotoFrame | null) => { if (next && JSON.stringify(next) !== JSON.stringify(frame.value)) frame.value = next }

    if (import.meta.client) {
      // nothing in a template reads the choice, only <html>: the newest known one is taken at once
      const state = (window as Window & { __SITE_STATE?: { frame?: unknown } }).__SITE_STATE
      if (state?.frame) set(frameOf(state.frame))
    }
    if (frame.value === null) {
      if (import.meta.server) set(await read())
      else void read().then(set)
    }

    const attrs = computed(() => frameAttrs(frame.value))
    useHead({
      htmlAttrs: {
        'data-frame': () => attrs.value['data-frame'],
        'data-frame-cards': () => attrs.value['data-frame-cards'],
        'data-frame-still': () => attrs.value['data-frame-still'],
      },
    })

    return { provide: { photoFrames: { refresh: async () => set(await read()), set: (raw: unknown) => set(frameOf(raw)) } } }
  },
})
