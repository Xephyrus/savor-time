/** 防止启动/登录流程里连续 reLaunch 触发微信 routeDone webviewId 错误。 */

let relaunchTimer: ReturnType<typeof setTimeout> | null = null
let relaunchUrl = ''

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
 * 微信小程序在 onLoad 同期 reLaunch 容易报 routeDone webviewId is not found。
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

    uni.reLaunch({ url: pending })
  }, delayMs)
}

export function safeNavigateTo(url: string, delayMs = 60) {
  setTimeout(() => {
    uni.navigateTo({
      url,
      fail: () => {
        uni.reLaunch({ url })
      },
    })
  }, delayMs)
}
