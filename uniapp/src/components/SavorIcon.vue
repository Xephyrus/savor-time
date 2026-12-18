<script setup lang="ts">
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
  | 'chevron'
  | 'plus'
  | 'minus'
  | 'check'
  | 'alert'

type IconTone = 'brand' | 'green' | 'navy' | 'warm' | 'plain' | 'muted' | 'ink' | 'current'
type IconSize = 'xs' | 'sm' | 'md' | 'lg'

withDefaults(
  defineProps<{
    name: IconName
    tone?: IconTone
    size?: IconSize
    /** bare：无色块底，适合箭头/加减；tile：入口色块 */
    variant?: 'tile' | 'bare'
  }>(),
  {
    tone: 'brand',
    size: 'md',
    variant: 'tile',
  },
)
</script>

<template>
  <view
    class="savor-icon"
    :class="[`tone-${tone}`, `size-${size}`, `variant-${variant}`, `name-${name}`]"
  >
    <!-- chevron -->
    <view v-if="name === 'chevron'" class="shape chevron"></view>

    <!-- plus / minus -->
    <view v-else-if="name === 'plus'" class="shape plus">
      <view class="bar h"></view>
      <view class="bar v"></view>
    </view>
    <view v-else-if="name === 'minus'" class="shape minus">
      <view class="bar h"></view>
    </view>

    <!-- check -->
    <view v-else-if="name === 'check'" class="shape check"></view>

    <!-- search -->
    <view v-else-if="name === 'search'" class="shape search">
      <view class="lens"></view>
      <view class="handle"></view>
    </view>

    <!-- cart -->
    <view v-else-if="name === 'cart'" class="shape cart">
      <view class="basket"></view>
      <view class="wheel left"></view>
      <view class="wheel right"></view>
    </view>

    <!-- coupon -->
    <view v-else-if="name === 'coupon'" class="shape coupon">
      <view class="ticket"></view>
      <view class="notch top"></view>
      <view class="notch bottom"></view>
      <view class="dash"></view>
    </view>

    <!-- order / browse document -->
    <view v-else-if="name === 'order' || name === 'browse'" class="shape doc">
      <view class="page"></view>
      <view class="line a"></view>
      <view class="line b"></view>
      <view class="line c"></view>
    </view>

    <!-- member -->
    <view v-else-if="name === 'member'" class="shape member">
      <view class="head"></view>
      <view class="body"></view>
    </view>

    <!-- dine / table -->
    <view v-else-if="name === 'dine'" class="shape dine">
      <view class="plate"></view>
      <view class="stem"></view>
      <view class="base"></view>
    </view>

    <!-- delivery -->
    <view v-else-if="name === 'delivery'" class="shape delivery">
      <view class="box"></view>
      <view class="arrow"></view>
    </view>

    <!-- gift -->
    <view v-else-if="name === 'gift'" class="shape gift">
      <view class="lid"></view>
      <view class="box"></view>
      <view class="ribbon-v"></view>
      <view class="ribbon-h"></view>
    </view>

    <!-- alert -->
    <view v-else-if="name === 'alert'" class="shape alert">
      <view class="bang"></view>
      <view class="dot"></view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.savor-icon {
  position: relative;
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
}

.variant-tile {
  border-radius: 20rpx;
}

.variant-bare {
  background: transparent !important;
}

.size-xs {
  width: 28rpx;
  height: 28rpx;
}

.size-sm {
  width: 56rpx;
  height: 56rpx;
}

.size-md {
  width: 72rpx;
  height: 72rpx;
}

.size-lg {
  width: 88rpx;
  height: 88rpx;
}

.variant-bare.size-xs {
  width: 24rpx;
  height: 24rpx;
}

.variant-bare.size-sm {
  width: 32rpx;
  height: 32rpx;
}

.variant-bare.size-md {
  width: 40rpx;
  height: 40rpx;
}

.variant-bare.size-lg {
  width: 72rpx;
  height: 72rpx;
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

.tone-muted {
  color: #8c8c8c;
  background: transparent;
}

.tone-ink {
  color: #1a1a1a;
  background: transparent;
}

.tone-current {
  color: currentColor;
  background: transparent;
}

.shape {
  position: relative;
  width: 46%;
  height: 46%;
}

.variant-bare .shape {
  width: 70%;
  height: 70%;
}

/* chevron › */
.chevron {
  width: 36%;
  height: 36%;
  border-right: 4rpx solid currentColor;
  border-top: 4rpx solid currentColor;
  border-radius: 2rpx;
  transform: rotate(45deg);
  box-sizing: border-box;
}

.size-xs .chevron {
  border-width: 3rpx;
}

/* plus / minus */
.plus,
.minus {
  width: 50%;
  height: 50%;
}

.bar {
  position: absolute;
  top: 50%;
  left: 50%;
  background: currentColor;
  border-radius: 999rpx;
  transform: translate(-50%, -50%);
}

.bar.h {
  width: 100%;
  height: 4rpx;
}

.bar.v {
  width: 4rpx;
  height: 100%;
}

.size-xs .bar.h,
.size-sm.variant-bare .bar.h {
  height: 3rpx;
}

.size-xs .bar.v,
.size-sm.variant-bare .bar.v {
  width: 3rpx;
}

/* check ✓ */
.check {
  width: 42%;
  height: 24%;
  margin-top: -8%;
  border-left: 4rpx solid currentColor;
  border-bottom: 4rpx solid currentColor;
  transform: rotate(-45deg);
  box-sizing: border-box;
}

/* search */
.search {
  width: 54%;
  height: 54%;
}

.lens {
  position: absolute;
  top: 0;
  left: 0;
  width: 70%;
  height: 70%;
  border: 4rpx solid currentColor;
  border-radius: 50%;
  box-sizing: border-box;
}

.handle {
  position: absolute;
  right: 4%;
  bottom: 8%;
  width: 36%;
  height: 4rpx;
  background: currentColor;
  border-radius: 999rpx;
  transform: rotate(45deg);
  transform-origin: left center;
}

/* cart */
.cart {
  width: 58%;
  height: 52%;
}

.basket {
  position: absolute;
  top: 8%;
  left: 8%;
  width: 84%;
  height: 62%;
  border: 4rpx solid currentColor;
  border-top: 0;
  border-radius: 0 0 8rpx 8rpx;
  box-sizing: border-box;
}

.basket::before {
  position: absolute;
  top: -18%;
  left: -6%;
  width: 28%;
  height: 4rpx;
  background: currentColor;
  content: '';
  transform: rotate(-28deg);
}

.wheel {
  position: absolute;
  bottom: 0;
  width: 10rpx;
  height: 10rpx;
  border: 3rpx solid currentColor;
  border-radius: 50%;
  box-sizing: border-box;
}

.wheel.left {
  left: 22%;
}

.wheel.right {
  right: 18%;
}

/* coupon ticket */
.coupon {
  width: 58%;
  height: 42%;
}

.ticket {
  position: absolute;
  inset: 0;
  border: 4rpx solid currentColor;
  border-radius: 6rpx;
  box-sizing: border-box;
}

.notch {
  position: absolute;
  left: 38%;
  width: 12rpx;
  height: 12rpx;
  border: 3rpx solid currentColor;
  border-radius: 50%;
  background: transparent;
  box-sizing: border-box;
}

.variant-tile .notch {
  background: #fff;
}

.tone-plain .notch {
  background: #e60012;
}

.notch.top {
  top: -7rpx;
}

.notch.bottom {
  bottom: -7rpx;
}

.dash {
  position: absolute;
  top: 18%;
  bottom: 18%;
  left: 42%;
  border-left: 3rpx dashed currentColor;
  opacity: 0.7;
}

/* document */
.doc {
  width: 46%;
  height: 56%;
}

.page {
  position: absolute;
  inset: 0;
  border: 4rpx solid currentColor;
  border-radius: 4rpx 4rpx 6rpx 6rpx;
  box-sizing: border-box;
}

.line {
  position: absolute;
  left: 18%;
  right: 18%;
  height: 3rpx;
  background: currentColor;
  border-radius: 999rpx;
  opacity: 0.85;
}

.line.a {
  top: 28%;
}

.line.b {
  top: 48%;
}

.line.c {
  top: 68%;
  right: 32%;
}

/* member */
.member {
  width: 50%;
  height: 56%;
}

.head {
  position: absolute;
  top: 0;
  left: 50%;
  width: 42%;
  height: 38%;
  border: 4rpx solid currentColor;
  border-radius: 50%;
  transform: translateX(-50%);
  box-sizing: border-box;
}

.body {
  position: absolute;
  bottom: 0;
  left: 50%;
  width: 78%;
  height: 42%;
  border: 4rpx solid currentColor;
  border-bottom: 0;
  border-radius: 40rpx 40rpx 0 0;
  transform: translateX(-50%);
  box-sizing: border-box;
}

/* dine plate */
.dine {
  width: 58%;
  height: 52%;
}

.plate {
  position: absolute;
  top: 0;
  left: 50%;
  width: 86%;
  height: 56%;
  border: 4rpx solid currentColor;
  border-radius: 50%;
  transform: translateX(-50%);
  box-sizing: border-box;
}

.stem {
  position: absolute;
  top: 52%;
  left: 50%;
  width: 4rpx;
  height: 28%;
  background: currentColor;
  transform: translateX(-50%);
}

.base {
  position: absolute;
  bottom: 0;
  left: 50%;
  width: 56%;
  height: 4rpx;
  background: currentColor;
  border-radius: 999rpx;
  transform: translateX(-50%);
}

/* delivery */
.delivery {
  width: 58%;
  height: 48%;
}

.delivery .box {
  position: absolute;
  left: 0;
  top: 18%;
  width: 58%;
  height: 64%;
  border: 4rpx solid currentColor;
  border-radius: 4rpx;
  box-sizing: border-box;
}

.delivery .arrow {
  position: absolute;
  right: 4%;
  top: 42%;
  width: 36%;
  height: 4rpx;
  background: currentColor;
}

.delivery .arrow::after {
  position: absolute;
  right: 0;
  top: 50%;
  width: 12rpx;
  height: 12rpx;
  border-right: 4rpx solid currentColor;
  border-top: 4rpx solid currentColor;
  content: '';
  transform: translateY(-50%) rotate(45deg);
  box-sizing: border-box;
}

/* gift */
.gift {
  width: 54%;
  height: 54%;
}

.gift .lid {
  position: absolute;
  top: 18%;
  left: 0;
  width: 100%;
  height: 18%;
  border: 4rpx solid currentColor;
  border-radius: 4rpx;
  box-sizing: border-box;
}

.gift .box {
  position: absolute;
  top: 36%;
  left: 8%;
  width: 84%;
  height: 56%;
  border: 4rpx solid currentColor;
  border-radius: 4rpx;
  box-sizing: border-box;
}

.ribbon-v {
  position: absolute;
  top: 18%;
  bottom: 8%;
  left: 50%;
  width: 4rpx;
  background: currentColor;
  transform: translateX(-50%);
}

.ribbon-h {
  position: absolute;
  top: 48%;
  left: 8%;
  right: 8%;
  height: 4rpx;
  background: currentColor;
}

/* alert */
.alert {
  width: 22%;
  height: 58%;
}

.bang {
  position: absolute;
  top: 0;
  left: 50%;
  width: 5rpx;
  height: 62%;
  background: currentColor;
  border-radius: 999rpx;
  transform: translateX(-50%);
}

.dot {
  position: absolute;
  bottom: 0;
  left: 50%;
  width: 8rpx;
  height: 8rpx;
  background: currentColor;
  border-radius: 50%;
  transform: translateX(-50%);
}
</style>
