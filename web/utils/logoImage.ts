/**
 * A logo as people send it (a wide empty margin, a transparent or a white ground) made ready for its plate, in the
 * browser before the upload: the margin is cut, the ground becomes white, the size is brought down to what a plate
 * needs, and the brand's colour is read from it as a suggestion.
 */
const MAX_WORK = 1600
const MAX_OUT = 640

export class LogoError extends Error {
  constructor(public readonly reason: 'unreadable' | 'white') { super(reason) }
}

export async function prepareLogo(file: File): Promise<{ file: File; color: string | null }> {
  const bitmap = await createImageBitmap(file).catch(() => { throw new LogoError('unreadable') })
  const scale = Math.min(1, MAX_WORK / Math.max(bitmap.width, bitmap.height))
  const w = Math.max(1, Math.round(bitmap.width * scale))
  const h = Math.max(1, Math.round(bitmap.height * scale))
  const work = document.createElement('canvas')
  work.width = w
  work.height = h
  const ctx = work.getContext('2d', { willReadFrequently: true })
  if (!ctx) throw new LogoError('unreadable')
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, w, h)
  ctx.drawImage(bitmap, 0, 0, w, h)
  bitmap.close()

  const px = ctx.getImageData(0, 0, w, h).data
  let x0 = w; let y0 = h; let x1 = -1; let y1 = -1
  // colours counted in coarse steps; greys and near blacks are ink, not the brand's colour
  const bins = new Map<number, { n: number; r: number; g: number; b: number }>()
  for (let y = 0; y < h; y++) {
    for (let x = 0; x < w; x++) {
      const i = (y * w + x) * 4
      const r = px[i]!; const g = px[i + 1]!; const b = px[i + 2]!
      const lo = Math.min(r, g, b); const hi = Math.max(r, g, b)
      if (lo > 243) continue
      if (x < x0) x0 = x
      if (x > x1) x1 = x
      if (y < y0) y0 = y
      if (y > y1) y1 = y
      if (hi - lo < 40 || hi < 60) continue
      const key = ((r >> 5) << 6) | ((g >> 5) << 3) | (b >> 5)
      const bin = bins.get(key) ?? { n: 0, r: 0, g: 0, b: 0 }
      bin.n++; bin.r += r; bin.g += g; bin.b += b
      bins.set(key, bin)
    }
  }
  if (x1 < x0) throw new LogoError('white')

  const cw = x1 - x0 + 1
  const ch = y1 - y0 + 1
  const fit = Math.min(1, MAX_OUT / Math.max(cw, ch))
  const out = document.createElement('canvas')
  out.width = Math.max(1, Math.round(cw * fit))
  out.height = Math.max(1, Math.round(ch * fit))
  const o = out.getContext('2d')
  if (!o) throw new LogoError('unreadable')
  o.imageSmoothingQuality = 'high'
  o.fillStyle = '#fff'
  o.fillRect(0, 0, out.width, out.height)
  o.drawImage(work, x0, y0, cw, ch, 0, 0, out.width, out.height)
  const blob = await new Promise<Blob | null>((resolve) => { out.toBlob(resolve, 'image/png') })
  if (!blob) throw new LogoError('unreadable')

  const top = [...bins.values()].sort((a, b) => b.n - a.n)[0]
  const hex = (v: number) => Math.round(v).toString(16).padStart(2, '0')
  const color = top && top.n > 40 ? `#${hex(top.r / top.n)}${hex(top.g / top.n)}${hex(top.b / top.n)}`.toUpperCase() : null
  return { file: new File([blob], `${file.name.replace(/\.[^.]+$/, '') || 'logo'}.png`, { type: 'image/png' }), color }
}
