export type SafeAreaInsets = {
  top: number
  right: number
  bottom: number
  left: number
}

const ZERO: SafeAreaInsets = { top: 0, right: 0, bottom: 0, left: 0 }

let cached: SafeAreaInsets | null = null

function normalize(raw: Partial<SafeAreaInsets> | undefined | null): SafeAreaInsets {
  return {
    top: Math.max(0, Number(raw?.top) || 0),
    right: Math.max(0, Number(raw?.right) || 0),
    bottom: Math.max(0, Number(raw?.bottom) || 0),
    left: Math.max(0, Number(raw?.left) || 0),
  }
}

function fromSafeArea(
  safeArea: { top: number; left: number; right: number; bottom: number },
  screenWidth: number,
  screenHeight: number,
): SafeAreaInsets {
  return normalize({
    top: safeArea.top,
    left: safeArea.left,
    right: Math.max(0, screenWidth - safeArea.right),
    bottom: Math.max(0, screenHeight - safeArea.bottom),
  })
}

/**
 * 使用官方推荐的 getWindowInfo，兼容 HarmonyOS（基础库 ≥ 3.7.0）。
 * 不再调用已弃用的 getSystemInfo / getSystemInfoSync。
 */
function readWindowInsets(): SafeAreaInsets {
  try {
    if (typeof uni.getWindowInfo !== 'function') {
      return { ...ZERO }
    }

    const info = uni.getWindowInfo()

    if (info?.safeAreaInsets) {
      return normalize(info.safeAreaInsets)
    }

    if (info?.safeArea && typeof info.screenWidth === 'number' && typeof info.screenHeight === 'number') {
      return fromSafeArea(info.safeArea, info.screenWidth, info.screenHeight)
    }
  } catch {
    // Keep zero insets when the new API is unavailable.
  }

  return { ...ZERO }
}

/** Prefer getWindowInfo (Harmony / newer base lib). */
export function getSafeAreaInsets(force = false): SafeAreaInsets {
  if (cached && !force) {
    return cached
  }

  cached = readWindowInsets()
  return cached
}

export function refreshSafeAreaInsets(): SafeAreaInsets {
  return getSafeAreaInsets(true)
}

/** CSS variables for page roots; works with env()/constant() cascade in App styles. */
export function safeAreaCssVars(insets: SafeAreaInsets = getSafeAreaInsets()): Record<string, string> {
  return {
    '--safe-area-top': `${insets.top}px`,
    '--safe-area-right': `${insets.right}px`,
    '--safe-area-bottom': `${insets.bottom}px`,
    '--safe-area-left': `${insets.left}px`,
  }
}

/** Fixed bottom dock padding: rpx extra + measured inset (px). */
export function safeDockPaddingStyle(extraRpx: number, insets: SafeAreaInsets = getSafeAreaInsets()) {
  const extraPx = typeof uni.upx2px === 'function' ? uni.upx2px(extraRpx) : extraRpx / 2

  return {
    paddingBottom: `${Math.round(extraPx + insets.bottom)}px`,
  }
}

/** 使用 getDeviceInfo 判断 iOS / HarmonyOS 等需要额外关注底部安全区的平台。 */
export function isNotchLikePlatform(): boolean {
  try {
    if (typeof uni.getDeviceInfo !== 'function') {
      return false
    }

    const device = uni.getDeviceInfo()
    const blob = `${device.platform || ''} ${device.system || ''} ${device.brand || ''}`.toLowerCase()

    return (
      blob.includes('ios')
      || blob.includes('iphone')
      || blob.includes('ipad')
      || blob.includes('ohos')
      || blob.includes('harmony')
    )
  } catch {
    return false
  }
}
