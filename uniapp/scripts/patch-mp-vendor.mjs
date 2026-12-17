/**
 * uni-app 运行时仍会把 wx.getSystemInfoSync 作为新 API 的回退打进 vendor.js，
 * 微信开发者工具会因此弹出 HarmonyOS / 弃用提示。
 * 在基础库已提供 getWindowInfo / getDeviceInfo / getAppBaseInfo 的前提下，
 * 编译后去掉这些回退即可消除警告。
 */
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const targets = [
  path.join(root, 'dist/build/mp-weixin/common/vendor.js'),
  path.join(root, 'dist/dev/mp-weixin/common/vendor.js'),
]

function patch(source) {
  let next = source
  const before = (next.match(/getSystemInfoSync/g) || []).length

  // production (minified) + development fallbacks: || wx.getSystemInfoSync()
  next = next.replace(/\|\|\s*wx\.getSystemInfoSync\(\)/g, '')

  // production: ||(Cn.getX=Cn.getSystemInfoSync)
  next = next.replace(/\|\|\(Cn\.getAppBaseInfo=Cn\.getSystemInfoSync\)/g, '')
  next = next.replace(/\|\|\(Cn\.getWindowInfo=Cn\.getSystemInfoSync\)/g, '')
  next = next.replace(/\|\|\(Cn\.getDeviceInfo=Cn\.getSystemInfoSync\)/g, '')
  next = next.replace(/In\|\|\(In=Cn\.getSystemInfoSync\(\)\);/g, 'In||(In={});')

  // development: if (!wx$2.getX || !wx$2.getX()) { wx$2.getX = wx$2.getSystemInfoSync }
  next = next.replace(
    /if\s*\(\s*!wx\$2\.getAppBaseInfo\s*\|\|\s*!wx\$2\.getAppBaseInfo\(\)\s*\)\s*\{\s*wx\$2\.getAppBaseInfo\s*=\s*wx\$2\.getSystemInfoSync;\s*\}/g,
    '',
  )
  next = next.replace(
    /if\s*\(\s*!wx\$2\.getWindowInfo\s*\|\|\s*!wx\$2\.getWindowInfo\(\)\s*\)\s*\{\s*wx\$2\.getWindowInfo\s*=\s*wx\$2\.getSystemInfoSync;\s*\}/g,
    '',
  )
  next = next.replace(
    /if\s*\(\s*!wx\$2\.getDeviceInfo\s*\|\|\s*!wx\$2\.getDeviceInfo\(\)\s*\)\s*\{\s*wx\$2\.getDeviceInfo\s*=\s*wx\$2\.getSystemInfoSync;\s*\}/g,
    '',
  )
  next = next.replace(
    /if\s*\(\s*!baseInfo\s*\)\s*\{\s*baseInfo\s*=\s*wx\$2\.getSystemInfoSync\(\);\s*\}/g,
    'if (!baseInfo) { baseInfo = {}; }',
  )

  const after = (next.match(/getSystemInfoSync/g) || []).length
  return { next, before, after, changed: next !== source }
}

let patched = 0

for (const file of targets) {
  if (!fs.existsSync(file)) {
    continue
  }

  const source = fs.readFileSync(file, 'utf8')
  const { next, before, after, changed } = patch(source)

  if (!changed) {
    console.log(`[patch-mp-vendor] skip ${path.relative(root, file)} (no fallback patterns, refs=${before})`)
    continue
  }

  fs.writeFileSync(file, next)
  patched += 1
  console.log(
    `[patch-mp-vendor] ${path.relative(root, file)} getSystemInfoSync ${before} → ${after}`,
  )
}

if (patched === 0) {
  console.log('[patch-mp-vendor] no vendor.js updated (build first if missing)')
}
