/**
 * Generate admin public brand icons from assets/brand.png
 * Usage: node scripts/generate-admin-brand-assets.mjs
 * Requires: sharp, png-to-ico (via pnpm dlx or local install)
 */
import fs from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import sharp from 'sharp'
import pngToIco from 'png-to-ico'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const srcPath = path.join(root, 'assets', 'brand.png')
const outDir = path.join(root, 'admin', 'public')

/** Near-white outside the circular mark → transparent */
async function withTransparentBackdrop(input) {
  const { data, info } = await sharp(input)
    .ensureAlpha()
    .raw()
    .toBuffer({ resolveWithObject: true })

  const px = Buffer.from(data)
  for (let i = 0; i < px.length; i += 4) {
    const r = px[i]
    const g = px[i + 1]
    const b = px[i + 2]
    // Keep logo oranges/browns/greens; punch out paper white corners
    if (r > 245 && g > 245 && b > 245) {
      px[i + 3] = 0
    }
  }

  return sharp(px, {
    raw: { width: info.width, height: info.height, channels: 4 },
  }).png()
}

async function writePng(pipeline, size, filename) {
  const dest = path.join(outDir, filename)
  await pipeline
    .clone()
    .resize(size, size, { fit: 'cover', position: 'centre' })
    .png({ compressionLevel: 9 })
    .toFile(dest)
  console.log(`wrote ${path.relative(root, dest)} (${size}x${size})`)
  return dest
}

async function main() {
  const meta = await sharp(srcPath).metadata()
  console.log(`source ${path.relative(root, srcPath)} ${meta.width}x${meta.height}`)

  await fs.mkdir(outDir, { recursive: true })

  const base = await withTransparentBackdrop(srcPath)

  // UI mark (sidebar / login)
  await writePng(base, 192, 'brand-mark.png')
  await writePng(base, 64, 'brand-mark-64.png')

  // Favicon / PWA set
  const png16 = await writePng(base, 16, 'favicon-16x16.png')
  const png32 = await writePng(base, 32, 'favicon-32x32.png')
  const png48 = await writePng(base, 48, 'favicon-48x48.png')
  await writePng(base, 180, 'apple-touch-icon.png')
  await writePng(base, 192, 'android-chrome-192x192.png')
  await writePng(base, 512, 'android-chrome-512x512.png')

  const ico = await pngToIco([png16, png32, png48])
  const icoPath = path.join(outDir, 'favicon.ico')
  await fs.writeFile(icoPath, ico)
  console.log(`wrote ${path.relative(root, icoPath)}`)

  // Site web manifest
  const manifest = {
    name: 'SavorTime 管理后台',
    short_name: 'SavorTime',
    description: '好食光点餐平台门店工作台',
    start_url: '/',
    display: 'standalone',
    background_color: '#f2f4f2',
    theme_color: '#2f6a4e',
    icons: [
      {
        src: '/android-chrome-192x192.png',
        sizes: '192x192',
        type: 'image/png',
      },
      {
        src: '/android-chrome-512x512.png',
        sizes: '512x512',
        type: 'image/png',
      },
    ],
  }
  const manifestPath = path.join(outDir, 'site.webmanifest')
  await fs.writeFile(manifestPath, `${JSON.stringify(manifest, null, 2)}\n`, 'utf8')
  console.log(`wrote ${path.relative(root, manifestPath)}`)
}

main().catch((error) => {
  console.error(error)
  process.exit(1)
})
