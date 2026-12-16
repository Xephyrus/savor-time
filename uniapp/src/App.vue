<script setup lang="ts">
import { onLaunch } from '@dcloudio/uni-app'

onLaunch(() => {
  // Auth and dining context are restored from local storage by their Pinia stores.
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
  background: var(--savor-cream);
  color: var(--savor-ink);
  font-family:
    'PingFang SC', 'Microsoft YaHei', 'Noto Sans SC', system-ui, sans-serif;
  font-size: 28rpx;
  line-height: 1.6;
}
</style>
