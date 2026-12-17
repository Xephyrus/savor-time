<script setup lang="ts">
import { onLaunch, onShow } from '@dcloudio/uni-app'
import { refreshSafeAreaInsets } from '@/utils/safe-area'

onLaunch(() => {
  refreshSafeAreaInsets()
})

onShow(() => {
  refreshSafeAreaInsets()
})
</script>

<style lang="scss">
page {
  --savor-ink: #1a1a1a;
  --savor-muted: #8c8c8c;
  --savor-muted-strong: #595959;
  --savor-brand: #e60012;
  --savor-brand-dark: #c40010;
  --savor-paper: #ffffff;
  --savor-cream: #f5f5f5;
  --savor-radius: 24rpx;
  --savor-radius-sm: 16rpx;
  --savor-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.06);
  --savor-shadow-strong: 0 12rpx 32rpx rgba(0, 0, 0, 0.1);
  --savor-card-shadow: var(--savor-shadow);
  --wot-color-theme: #e60012;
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

.savor-page-safe {
  padding-bottom: calc(48rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
}

.savor-card {
  background: var(--savor-paper);
  border-radius: var(--savor-radius);
  box-shadow: var(--savor-shadow);
}
</style>
