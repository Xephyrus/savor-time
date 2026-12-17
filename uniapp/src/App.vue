<script setup lang="ts">
import { onLaunch, onShow } from '@dcloudio/uni-app'
import { refreshSafeAreaInsets } from '@/utils/safe-area'

onLaunch(() => {
  refreshSafeAreaInsets()
})

onShow(() => {
  // 横竖屏 / 分屏后安全区可能变化（尤其 iOS、鸿蒙）。
  refreshSafeAreaInsets()
})
</script>

<style lang="scss">
page {
  --savor-ink: #2e2119;
  --savor-muted: #7e6d60;
  --savor-brand: #e86834;
  --savor-brand-dark: #a64420;
  --savor-paper: #fffdf9;
  --savor-cream: #fbf5ed;
  --wot-color-theme: #e86834;
  --safe-area-top: 0px;
  --safe-area-right: 0px;
  --safe-area-bottom: 0px;
  --safe-area-left: 0px;
  background: var(--savor-cream);
  color: var(--savor-ink);
  font-family:
    'PingFang SC', 'Microsoft YaHei', 'Noto Sans SC', system-ui, sans-serif;
  font-size: 28rpx;
  line-height: 1.6;
}

/*
 * 页面滚到底部时的安全距离。
 * 只写 constant → env，避免被默认 --safe-area-bottom: 0px 盖住。
 */
.savor-page-safe {
  padding-bottom: calc(48rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
}
</style>
