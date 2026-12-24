/**
 * A photo as a phone or a camera gives it, made ready before the upload: turned the right way up (the rotation is only
 * a note inside the file), no wider than a page needs, and light enough for the upload limit.
 */
const MAX_SIDE = 2000

export async function preparePhoto(file: File): Promise<File> {
  // an animation would lose its movement
  if (file.type === 'image/gif') return file
  const bitmap = await createImageBitmap(file).catch(() => null)
  if (!bitmap) return file
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  const ctx = canvas.getContext('2d')
  if (!ctx) { bitmap.close(); return file }
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  // WebP keeps a transparent ground; a browser that cannot write it answers with PNG, so JPEG is asked for instead
  const as = (type: string) => new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, type, 0.9) })
  let blob = await as('image/webp')
  if (blob?.type !== 'image/webp') blob = await as(file.type === 'image/png' ? 'image/png' : 'image/jpeg')
  if (!blob) return file
  return new File([blob], `${file.name.replace(/\.[^.]+$/, '') || 'photo'}.${blob.type.split('/')[1]}`, { type: blob.type })
}
