/** 防止启动/登录流程里连续 reLaunch 触发微信 routeDone webviewId 错误。 */

const TAB_PAGES = new Set([
  '/pages/index/index',
  '/pages/menu/menu',
  '/pages/orders/orders',
  '/pages/mine/mine',
])

let relaunchTimer: ReturnType<typeof setTimeout> | null = null
let relaunchUrl = ''

export function isTabPage(url: string): boolean {
  const path = url.split('?')[0]
  return TAB_PAGES.has(path)
}

export function getCurrentRoute(): string {
  try {
    const pages = getCurrentPages()
    const current = pages[pages.length - 1] as { route?: string } | undefined

    if (current?.route) {
      return `/${current.route}`
    }
  } catch {
    // ignore
  }

  return ''
}

export function isCurrentRoute(path: string): boolean {
  const route = getCurrentRoute()
  const normalized = path.split('?')[0]

  return route === normalized || route.startsWith(`${normalized}/`)
}

/**
 * 延迟 reLaunch，并合并同一目标的重复调用。
 * Tab 页目标改用 switchTab / reLaunch 到首页再 switch。
 */
export function safeReLaunch(url: string, delayMs = 60) {
  const path = url.split('?')[0]

  if (isCurrentRoute(path)) {
    return
  }

  if (relaunchUrl === url && relaunchTimer) {
    return
  }

  relaunchUrl = url

  if (relaunchTimer) {
    clearTimeout(relaunchTimer)
  }

  relaunchTimer = setTimeout(() => {
    relaunchTimer = null
    const pending = relaunchUrl
    relaunchUrl = ''

    if (!pending || isCurrentRoute(pending.split('?')[0])) {
      return
    }

    if (isTabPage(pending)) {
      const tabUrl = pending.split('?')[0]
      uni.switchTab({
        url: tabUrl,
        fail: () => {
          uni.reLaunch({ url: tabUrl })
        },
      })
      return
    }

    uni.reLaunch({ url: pending })
  }, delayMs)
}

export function safeNavigateTo(url: string, delayMs = 60) {
  const path = url.split('?')[0]

  setTimeout(() => {
    if (isTabPage(path)) {
      uni.switchTab({
        url: path,
        fail: () => {
          uni.reLaunch({ url: path })
        },
      })
      return
    }

    uni.navigateTo({
      url,
      fail: () => {
        uni.reLaunch({ url })
      },
    })
  }, delayMs)
}

export function switchTab(url: string) {
  const path = url.split('?')[0]
  uni.switchTab({
    url: path,
    fail: () => {
      uni.reLaunch({ url: path })
    },
  })
}
