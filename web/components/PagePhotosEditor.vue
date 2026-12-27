<script setup lang="ts">
/**
 * BRD-03 — the photo at the top of a public page (meta.hero_images of its CMS page): up to three on the home page, one
 * elsewhere, with the page's own photo until something is uploaded. On its own in admin → content → «صور الصفحات», and
 * inside the page editor (`embedded`), which saves it with the rest of the page.
 */
import { z, type ZodType } from 'zod'
import type { ContentItem, HeroImage } from '~/types/api'
import { publicPageDef } from '~/utils/pageSections'
import { confirmDialog, toastApiError, toastError, toastInfo, toastSuccess } from '~/utils/notify'
import { optionalText, RULES } from '~/utils/validation'

const props = defineProps<{ slug: keyof typeof PAGE_PHOTOS; embedded?: boolean }>()
const { t, locale } = useI18n()
const api = useApi()
const { uploading, upload } = useImageUpload()

const page = ref<ContentItem | null>(null)
const loading = ref(true)
const max = computed(() => (props.slug === 'home' ? RULES.heroImagesMax : 1))
const alts = { alt_ar: optionalText(RULES.titleMax), alt_en: optionalText(RULES.titleMax) }
const schema = z.object({ hero_images: z.array(z.looseObject({ url: z.string(), ...alts })).refine((a) => a.length <= max.value, { error: () => t('admin.content.hero.maxN', { n: max.value }) }) })
const aliases = Object.fromEntries(Array.from({ length: RULES.heroImagesMax }, (_, i) => [[`meta.hero_images.${i}.alt_ar`, `hero_images.${i}.alt_ar`], [`meta.hero_images.${i}.alt_en`, `hero_images.${i}.alt_en`]]).flat())
const form = useZodForm(schema as unknown as ZodType<{ hero_images: HeroImage[] }>, { hero_images: [] as HeroImage[] }, { aliases })
const images = computed(() => form.values.hero_images)

const text = (v?: string | null) => (v ?? '').trim() || null
const stored = () => images.value.map((i) => ({ url: i.url, path: i.path ?? null, alt_ar: text(i.alt_ar), alt_en: text(i.alt_en), width: i.width ?? null, height: i.height ?? null }))
const baseline = ref('[]')
const dirty = computed(() => !loading.value && JSON.stringify(stored()) !== baseline.value)

const load = async () => {
  loading.value = true
  const slug = props.slug
  try {
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug })).data
    if (slug !== props.slug) return
    page.value = list.find((p) => p.slug === slug) ?? null
    form.reset({ hero_images: (page.value?.meta?.hero_images ?? []).map((i) => ({ ...i })) })
    baseline.value = JSON.stringify(stored())
  } catch (e) { void toastApiError(e) } finally { if (slug === props.slug) loading.value = false }
}
onMounted(load)
watch(() => props.slug, load)

const alt = (img: HeroImage) => (locale.value === 'en' && img.alt_en ? img.alt_en : img.alt_ar) || ''
const nameOf = (img: HeroImage, i: number) => alt(img) || `${t('admin.content.hero.image')} ${i + 1}`
const onFile = async (f: File) => {
  // a page with one photo: the new one takes the place of the old one
  const replace = max.value === 1 && images.value.length === 1
  if (!replace && images.value.length >= max.value) return void toastError(t('admin.content.hero.maxN', { n: max.value }))
  const img = await upload(f)
  if (!img) return
  form.values.hero_images.splice(replace ? 0 : images.value.length, replace ? 1 : 0, { ...img, alt_ar: '', alt_en: '' })
  void toastSuccess(t('admin.content.hero.uploaded'))
}
const move = (i: number, by: -1 | 1) => {
  const a = form.values.hero_images
  if (i + by < 0 || i + by >= a.length) return
  ;[a[i], a[i + by]] = [a[i + by], a[i]]
}
const remove = async (i: number) => {
  const name = nameOf(images.value[i], i)
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  form.values.hero_images.splice(i, 1)
  form.clearErrors(['hero_images'])
  void toastInfo(t('admin.content.pendingSave', { name }))
}
/** True once the photos are stored; false when a field needs attention (its message is shown). */
const save = () => form.submit(async () => {
  const meta = { hero_images: stored() }
  if (page.value) await api.patch(`/admin/content/pages/${page.value.id}`, { meta })
  else await api.post('/admin/content/pages', { slug: props.slug, title_ar: publicPageDef(props.slug)?.label ?? props.slug, title_en: props.slug, is_published: true, meta })
  if (!props.embedded) void toastSuccess(t('notify.updated', { item: t('notify.entities.heroImages') }))
  await load()
})
defineExpose({ dirty, uploading, save })
</script>

<template>
  <div v-if="loading" class="text-muted">{{ $t('common.loading') }}</div>
  <form v-else novalidate @submit.prevent="save">
    <InlineAlert v-if="!page && !embedded" tone="info" class="mb-4">{{ $t('admin.content.hero.noPage') }}</InlineAlert>
    <ul v-if="images.length" class="space-y-4">
      <li v-for="(img, i) in images" :key="img.url" class="grid items-start gap-4 rounded-xl border border-border p-3 sm:grid-cols-[14rem_1fr_auto]">
        <img :src="img.url" :alt="alt(img)" :width="img.width ?? 400" :height="img.height ?? 300" loading="lazy" decoding="async" class="aspect-[4/3] w-full rounded-xl bg-surface object-cover">
        <div class="min-w-0 space-y-3">
          <FormField v-model="img.alt_ar" :name="`hero_images.${i}.alt_ar`" :label="$t('admin.content.hero.altAr')" :help="$t('admin.content.hero.altHelp')" :error="form.errors.value[`hero_images.${i}.alt_ar`]" :maxlength="RULES.titleMax" />
          <FormField v-model="img.alt_en" :name="`hero_images.${i}.alt_en`" :label="$t('admin.content.hero.altEn')" :error="form.errors.value[`hero_images.${i}.alt_en`]" :maxlength="RULES.titleMax" ltr />
          <p class="num ltr text-start text-xs text-muted">{{ img.width }}×{{ img.height }}</p>
        </div>
        <RowTools :index="i" :count="images.length" :name="nameOf(img, i)" class="sm:flex-col" @move="move(i, $event)" @remove="remove(i)" />
      </li>
    </ul>
    <!-- nothing uploaded: the page shows its default photo -->
    <div v-else class="grid items-center gap-4 rounded-xl border border-dashed border-border p-3 sm:grid-cols-[14rem_1fr]">
      <div class="aspect-[4/3] overflow-hidden rounded-xl bg-surface"><SitePhoto :name="PAGE_PHOTOS[slug]" sizes="224px" /></div>
      <div><p class="font-display font-bold text-ink">{{ $t('admin.content.hero.empty') }}</p><p class="mt-1 text-sm leading-7 text-muted">{{ $t('admin.content.hero.emptyText') }}</p></div>
    </div>
    <p v-if="form.errors.value.hero_images" class="error-text mt-2" role="alert">{{ form.errors.value.hero_images }}</p>
    <FileUpload v-if="max === 1 || images.length < max" class="mt-4" :label="$t(images.length && max === 1 ? 'admin.content.hero.replace' : 'admin.content.hero.upload')" accept=".jpg,.jpeg,.png,.webp,.gif" :max-mb="RULES.cmsImageMaxMb" :disabled="uploading" @file="onFile" @error="toastError($event)" />
    <p v-else class="mt-4 text-xs text-muted">{{ $t('admin.content.hero.maxN', { n: max }) }}</p>
    <p class="mt-3 text-sm leading-7 text-muted">{{ $t('admin.content.hero.noText') }}</p>
    <FormAlert :message="form.formError.value" class="mt-4" />
    <div v-if="!embedded" class="mt-5 flex justify-end"><AppButton type="submit" :loading="form.submitting.value" :disabled="uploading">{{ $t('common.save') }}</AppButton></div>
  </form>
</template>
