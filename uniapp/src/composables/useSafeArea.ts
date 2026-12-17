import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import {
  getSafeAreaInsets,
  refreshSafeAreaInsets,
  safeAreaCssVars,
  safeDockPaddingStyle,
  type SafeAreaInsets,
} from '@/utils/safe-area'

export function useSafeArea() {
  const insets = ref<SafeAreaInsets>(getSafeAreaInsets(true))

  function sync() {
    insets.value = refreshSafeAreaInsets()
  }

  onShow(() => {
    sync()
  })

  const cssVars = computed(() => safeAreaCssVars(insets.value))

  function dockStyle(extraRpx: number) {
    return computed(() => safeDockPaddingStyle(extraRpx, insets.value))
  }

  return {
    insets,
    cssVars,
    dockStyle,
    sync,
  }
}
