<script setup lang="ts">
import { computed } from 'vue'

type IconName =
  | 'dine'
  | 'browse'
  | 'member'
  | 'coupon'
  | 'order'
  | 'delivery'
  | 'cart'
  | 'search'
  | 'gift'

type IconTone = 'brand' | 'green' | 'navy' | 'warm' | 'plain'
type IconSize = 'sm' | 'md' | 'lg'

const props = withDefaults(
  defineProps<{
    name: IconName
    tone?: IconTone
    size?: IconSize
  }>(),
  {
    tone: 'brand',
    size: 'md',
  },
)

const glyphMap: Record<IconName, string> = {
  dine: '座',
  browse: '单',
  member: '会',
  coupon: '券',
  order: '订',
  delivery: '送',
  cart: '购',
  search: '搜',
  gift: '礼',
}

const glyph = computed(() => glyphMap[props.name] ?? '·')
</script>

<template>
  <view class="savor-icon" :class="[`tone-${tone}`, `size-${size}`]">
    <text class="savor-icon-glyph">{{ glyph }}</text>
  </view>
</template>

<style lang="scss" scoped>
.savor-icon {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 20rpx;
  font-weight: 700;
  line-height: 1;
}

.savor-icon-glyph {
  font-size: inherit;
  font-weight: 700;
  line-height: 1;
}

.size-sm {
  width: 56rpx;
  height: 56rpx;
  border-radius: 16rpx;
  font-size: 22rpx;
}

.size-md {
  width: 72rpx;
  height: 72rpx;
  border-radius: 20rpx;
  font-size: 28rpx;
}

.size-lg {
  width: 88rpx;
  height: 88rpx;
  border-radius: 24rpx;
  font-size: 34rpx;
}

.tone-brand {
  color: #e60012;
  background: rgba(230, 0, 18, 0.1);
}

.tone-green {
  color: #2f9b5a;
  background: rgba(47, 155, 90, 0.12);
}

.tone-navy {
  color: #1d3557;
  background: rgba(29, 53, 87, 0.1);
}

.tone-warm {
  color: #d97706;
  background: rgba(217, 119, 6, 0.12);
}

.tone-plain {
  color: #fff;
  background: rgba(255, 255, 255, 0.22);
}
</style>
