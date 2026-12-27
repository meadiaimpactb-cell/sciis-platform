import type { ContentImage } from '~/types/api'
import { parseApiError } from '~/utils/apiError'
import { toastApiError, toastError } from '~/utils/notify'
import { imageFileError, RULES } from '~/utils/validation'

/** Sends one picture of the site's content (POST /admin/content/media → WebP); null when it was refused, after saying why. */
export function useImageUpload() {
  const api = useApi()
  const { t } = useI18n()
  const uploading = ref(false)
  const upload = async (file: File, mime: RegExp = RULES.cmsImageMime): Promise<ContentImage | null> => {
    const problem = imageFileError(file, RULES.cmsImageMaxMb, mime)
    if (problem) { void toastError(problem); return null }
    uploading.value = true
    try {
      const fd = new FormData()
      fd.append('file', file)
      return (await api.post<{ data: ContentImage }>('/admin/content/media', fd)).data
    } catch (e) {
      const p = parseApiError(e)
      if (p.status === 422 || (p.status ?? 0) >= 500) void toastError(Object.values(p.errors)[0] ?? t('notify.uploadFailed'))
      else void toastApiError(e)
      return null
    } finally { uploading.value = false }
  }
  return { uploading, upload }
}
