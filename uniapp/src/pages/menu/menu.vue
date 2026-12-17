<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { fetchCart, removeCartItem, setCartItem } from '@/api/cart'
import { fetchMenu } from '@/api/menu'
import { ApiRequestError } from '@/api/request'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type {
  CartSummary,
  MenuData,
  MenuDish,
  MenuSku,
} from '@/types/customer'
import { useSafeArea } from '@/composables/useSafeArea'
import { formatPrice } from '@/utils/format'

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars, dockStyle } = useSafeArea()
const cartDockStyle = dockStyle(22)
const menu = ref<MenuData | null>(null)
const loading = ref(false)
const errorMessage = ref('')
const activeCategoryId = ref<number | null>(null)
const cart = ref<CartSummary | null>(null)
const updatingSkuId = ref<number | null>(null)

const activeCategory = computed(
  () =>
    menu.value?.categories.find((item) => item.id === activeCategoryId.value)
    ?? menu.value?.categories[0]
    ?? null,
)
const quantities = computed<Record<number, number>>(() => {
  const map: Record<number, number> = {}

  for (const item of cart.value?.items ?? []) {
    map[item.sku_id] = item.quantity
  }

  return map
})
const totalQuantity = computed(() => cart.value?.total_quantity ?? 0)
const totalAmount = computed(() => cart.value?.total_amount ?? 0)
const canCheckout = computed(
  () => Boolean(cart.value?.can_checkout && totalQuantity.value > 0),
)

function goHome() {
  if (getCurrentPages().length > 1) {
    uni.navigateBack({ delta: 1 })
  } else {
    uni.reLaunch({ url: '/pages/index/index' })
  }
}

function goOrders() {
  uni.navigateTo({ url: '/pages/orders/orders' })
}

function goCoupons() {
  uni.navigateTo({ url: '/pages/coupons/coupons' })
}

function selectCategory(categoryId: number) {
  activeCategoryId.value = categoryId
}

function quantityOf(skuId: number): number {
  return quantities.value[skuId] ?? 0
}

function dishInitial(dish: MenuDish): string {
  return dish.name.trim().slice(0, 1) || '味'
}

function skuStockText(sku: MenuSku): string {
  if (sku.stock === -1) {
    return '现做现卖'
  }

  if (sku.stock <= 5) {
    return `仅剩 ${sku.stock} 份`
  }

  return `库存 ${sku.stock} 份`
}

function plusDisabled(sku: MenuSku): boolean {
  if (!sku.available || sku.sold_out) {
    return true
  }

  const current = quantityOf(sku.id)

  return current >= 99 || (sku.stock >= 0 && current >= sku.stock)
}

async function loadCart() {
  const storeId = dining.context.storeId

  if (!storeId || !auth.isLoggedIn) {
    cart.value = null
    return
  }

  try {
    cart.value = await fetchCart(storeId, dining.context.tableId)
  } catch (error) {
    if (error instanceof ApiRequestError && error.code === 40100) {
      cart.value = null
    }
  }
}

async function loadMenu(showLoading = true) {
  if (!dining.hasContext) {
    errorMessage.value = '还没有桌码信息，请先扫码进入门店'
    return
  }

  if (showLoading) {
    loading.value = true
  }

  errorMessage.value = ''

  try {
    const result = await fetchMenu({
      store_id: dining.context.storeId ?? undefined,
      table_token: dining.context.tableToken || undefined,
    })
    menu.value = result
    dining.applyMenu(result)

    if (!result.categories.some((item) => item.id === activeCategoryId.value)) {
      activeCategoryId.value = result.categories[0]?.id ?? null
    }

    if (auth.isLoggedIn) {
      await loadCart()
    } else {
      cart.value = null
    }
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '菜单加载失败，请稍后重试'
  } finally {
    loading.value = false
    uni.stopPullDownRefresh()
  }
}

async function applyQuantity(sku: MenuSku, nextQuantity: number) {
  const storeId = dining.context.storeId

  if (!storeId || updatingSkuId.value !== null) {
    return
  }

  if (nextQuantity > 99) {
    uni.showToast({ title: '单个规格最多点 99 份', icon: 'none' })
    return
  }

  if (sku.stock >= 0 && nextQuantity > sku.stock) {
    uni.showToast({ title: '库存不足，请调整数量', icon: 'none' })
    return
  }

  updatingSkuId.value = sku.id

  try {
    cart.value = nextQuantity <= 0
      ? await removeCartItem(storeId, sku.id, dining.context.tableId)
      : await setCartItem(storeId, sku.id, nextQuantity, dining.context.tableId)
  } catch (error) {
    uni.showToast({
      title: error instanceof ApiRequestError ? error.message : '购物车更新失败，请稍后重试',
      icon: 'none',
    })
  } finally {
    updatingSkuId.value = null
  }
}

async function incrementSku(sku: MenuSku) {
  if (!sku.available || sku.sold_out) {
    uni.showToast({ title: '这个规格已经售罄了', icon: 'none' })
    return
  }

  if (!auth.requireLogin('/pages/menu/menu')) {
    return
  }

  await applyQuantity(sku, quantityOf(sku.id) + 1)
}

async function decrementSku(sku: MenuSku) {
  const current = quantityOf(sku.id)

  if (current <= 0) {
    return
  }

  await applyQuantity(sku, current - 1)
}

async function goCheckout() {
  if (totalQuantity.value <= 0) {
    uni.showToast({ title: '请先选择想吃的菜品', icon: 'none' })
    return
  }

  if (!canCheckout.value) {
    uni.showToast({ title: '购物车中有不可售商品，请先调整', icon: 'none' })
    return
  }

  if (!auth.requireLogin('/pages/menu/menu')) {
    return
  }

  uni.navigateTo({ url: '/pages/checkout/checkout' })
}

onLoad((options) => {
  dining.setFromParams((options ?? {}) as Record<string, unknown>)

  if (!auth.requireLogin('/pages/menu/menu')) {
    return
  }

  void loadMenu()
})

onShow(() => {
  if (!auth.requireLogin('/pages/menu/menu')) {
    return
  }

  if (menu.value) {
    void loadMenu(false)
  }
})

onPullDownRefresh(() => {
  void loadMenu(false)
})
</script>

<template>
  <view class="menu-page" :style="safeAreaVars">
    <view v-if="menu" class="store-head">
      <view class="store-head-main">
        <view class="store-brand">
          <text class="store-mark">食</text>
          <view class="store-copy">
            <text class="store-name">{{ menu.store.name }}</text>
            <text class="store-hours">{{ menu.store.business_hours || '欢迎光临 · 好食光' }}</text>
          </view>
        </view>
        <view class="head-actions">
          <text class="head-link" @click="goCoupons">领券</text>
          <text class="head-link" @click="goOrders">我的订单</text>
          <text class="head-link" @click="goHome">重新扫码</text>
        </view>
      </view>
      <view class="table-line">
        <view v-if="dining.hasTable" class="table-badge">
          <text class="table-dot"></text>
          <text>{{ dining.context.tableNo }} 桌 · {{ dining.context.tableId ? '堂食' : '桌台' }}</text>
        </view>
        <view v-else class="table-badge is-pickup">
          <text class="table-dot"></text>
          <text>自提到店 · 请到店取餐</text>
        </view>
        <text v-if="menu.store.address" class="store-address">{{ menu.store.address }}</text>
      </view>
    </view>

    <view v-if="menu" class="category-bar">
      <scroll-view scroll-x class="category-scroll" :show-scrollbar="false">
        <view class="category-row">
          <view
            v-for="category in menu.categories"
            :key="category.id"
            class="category-tab"
            :class="{ active: activeCategory?.id === category.id }"
            @click="selectCategory(category.id)"
          >
            <text>{{ category.name }}</text>
            <text class="category-count">{{ category.dishes.length }}</text>
          </view>
        </view>
      </scroll-view>
    </view>

    <view v-if="loading && !menu" class="state-panel">正在准备今日菜单…</view>
    <view v-else-if="errorMessage && !menu" class="state-panel">
      <text class="state-mark">码</text>
      <text class="state-title">{{ errorMessage }}</text>
      <text class="state-desc">请确认二维码来自门店餐桌，或返回首页重新扫码。</text>
      <button class="state-button" @click="loadMenu()">重新加载</button>
      <button class="state-button ghost" @click="goHome">返回首页</button>
    </view>
    <view v-else-if="menu && menu.categories.length === 0" class="state-panel">
      <text class="state-mark">味</text>
      <text class="state-title">菜单正在准备中</text>
      <text class="state-desc">门店还没有上架菜品，请稍后再来看看。</text>
      <button class="state-button" @click="loadMenu()">刷新菜单</button>
    </view>

    <view v-else-if="menu && activeCategory" class="menu-body">
      <view class="category-heading">
        <view>
          <text class="category-kicker">TODAY'S SELECTION</text>
          <text class="category-title">{{ activeCategory.name }}</text>
        </view>
        <text class="category-dishes">{{ activeCategory.dishes.length }} 道好味</text>
      </view>

      <view v-if="activeCategory.dishes.length === 0" class="empty-dishes">
        <text class="empty-title">这一栏暂时没有菜品</text>
        <text class="empty-desc">换一个分类看看吧。</text>
      </view>

      <view v-else class="dish-list">
        <view v-for="dish in activeCategory.dishes" :key="dish.id" class="dish-card">
          <view class="dish-top">
            <view class="dish-visual">
              <image
                v-if="dish.cover_url"
                :src="dish.cover_url"
                mode="aspectFill"
                class="dish-image"
              />
              <text v-else class="dish-initial">{{ dishInitial(dish) }}</text>
            </view>
            <view class="dish-copy">
              <view class="dish-title-row">
                <text class="dish-name">{{ dish.name }}</text>
                <text v-if="dish.is_recommend" class="recommend-tag">店长推荐</text>
              </view>
              <text class="dish-desc">{{ dish.description || '用好食材，认真做好每一餐。' }}</text>
              <text class="dish-price">{{ formatPrice(dish.price) }} <text class="price-from">起</text></text>
            </view>
          </view>

          <view class="sku-list">
            <view
              v-for="sku in dish.skus"
              :key="sku.id"
              class="sku-row"
              :class="{ unavailable: !sku.available || sku.sold_out }"
            >
              <view class="sku-copy">
                <text class="sku-name">{{ sku.spec_name }}</text>
                <view class="sku-meta">
                  <text class="sku-price">{{ formatPrice(sku.price) }}</text>
                  <text class="sku-stock">{{ skuStockText(sku) }}</text>
                </view>
              </view>
              <view class="sku-controls">
                <text v-if="!sku.available || sku.sold_out" class="sold-out-label">已售罄</text>
                <template v-else>
                  <view
                    v-if="quantityOf(sku.id) > 0"
                    class="stepper-button minus"
                    :class="{ busy: updatingSkuId === sku.id }"
                    @click="decrementSku(sku)"
                  >
                    −
                  </view>
                  <text v-if="quantityOf(sku.id) > 0" class="stepper-value">
                    {{ quantityOf(sku.id) }}
                  </text>
                  <view
                    class="stepper-button plus"
                    :class="{ disabled: plusDisabled(sku), busy: updatingSkuId === sku.id }"
                    @click="incrementSku(sku)"
                  >
                    +
                  </view>
                </template>
              </view>
            </view>
          </view>
        </view>
      </view>
    </view>

    <view v-if="menu" class="cart-dock" :style="cartDockStyle">
      <view class="cart-bar" :class="{ empty: totalQuantity === 0 }">
        <view class="cart-summary" @click="goOrders">
          <view class="cart-icon">
            <text class="cart-icon-glyph">袋</text>
            <text v-if="totalQuantity > 0" class="cart-badge">{{ totalQuantity }}</text>
          </view>
          <view class="cart-copy">
            <template v-if="totalQuantity > 0">
              <text class="cart-total">{{ formatPrice(totalAmount) }}</text>
              <text class="cart-note">已选 {{ totalQuantity }} 件 · {{ dining.hasTable ? '堂食' : '自提' }}</text>
            </template>
            <template v-else>
              <text class="cart-empty-title">还没选菜</text>
              <text class="cart-note">挑一道喜欢的开始吧</text>
            </template>
          </view>
        </view>
        <button
          class="checkout-button"
          :disabled="!canCheckout"
          @click="goCheckout"
        >
          去结算
        </button>
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.menu-page {
  min-height: 100vh;
  padding-bottom: calc(190rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(190rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(190rpx + var(--safe-area-bottom, 0px));
  background:
    radial-gradient(circle at 100% 0, rgba(242, 172, 113, 0.12), transparent 32%),
    #fbf5ed;
  box-sizing: border-box;
}

.store-head {
  padding: 30rpx 30rpx 26rpx;
  border-radius: 0 0 38rpx 38rpx;
  color: #fff7ef;
  background:
    radial-gradient(circle at 95% 12%, rgba(255, 176, 104, 0.46), transparent 34%),
    linear-gradient(135deg, #322117, #5d3020 62%, #a54b29);
}

.store-head-main {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16rpx;
}

.store-brand {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 16rpx;
}

.store-mark {
  display: flex;
  width: 78rpx;
  height: 78rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 24rpx 24rpx 24rpx 7rpx;
  color: #4f2b16;
  background: linear-gradient(140deg, #ffd099, #f2a25f);
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 46rpx;
  font-weight: 700;
}

.store-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 6rpx;
}

.store-name {
  overflow: hidden;
  color: #fff9f1;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 39rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.store-hours {
  overflow: hidden;
  color: #e4c4ac;
  font-size: 21rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.head-actions {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  align-items: flex-end;
  gap: 10rpx;
  padding-top: 5rpx;
}

.head-link {
  padding: 4rpx 0;
  color: #f3d1b5;
  font-size: 23rpx;
}

.table-line {
  display: flex;
  align-items: center;
  gap: 16rpx;
  margin-top: 24rpx;
}

.table-badge {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 9rpx;
  padding: 9rpx 18rpx;
  border: 1rpx solid rgba(255, 224, 196, 0.23);
  border-radius: 999rpx;
  color: #ffe2c6;
  background: rgba(255, 255, 255, 0.075);
  font-size: 23rpx;
}

.table-badge.is-pickup {
  color: #f7dfc7;
}

.table-dot {
  width: 10rpx;
  height: 10rpx;
  border-radius: 50%;
  background: #88d7a0;
  box-shadow: 0 0 0 5rpx rgba(131, 212, 156, 0.14);
}

.store-address {
  overflow: hidden;
  color: #c3a48e;
  font-size: 21rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-bar {
  position: sticky;
  z-index: 8;
  top: 0;
  padding: 21rpx 0 15rpx;
  background: rgba(251, 245, 237, 0.96);
}

.category-scroll {
  width: 100%;
  white-space: nowrap;
}

.category-row {
  display: inline-flex;
  gap: 12rpx;
  padding: 0 28rpx;
}

.category-tab {
  display: inline-flex;
  align-items: center;
  gap: 10rpx;
  padding: 15rpx 25rpx;
  border: 1rpx solid #ecdfd1;
  border-radius: 999rpx;
  color: #806b5c;
  background: rgba(255, 253, 249, 0.78);
  font-size: 26rpx;
  line-height: 1.3;
}

.category-tab.active {
  border-color: #472819;
  color: #fff8ef;
  background: #36241a;
  box-shadow: 0 8rpx 18rpx rgba(60, 35, 19, 0.16);
}

.category-count {
  color: #b39c89;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 20rpx;
  font-style: italic;
}

.category-tab.active .category-count {
  color: #eac8ac;
}

.menu-body {
  padding: 15rpx 28rpx 0;
}

.category-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16rpx;
  margin-bottom: 20rpx;
}

.category-kicker {
  display: block;
  color: #b37c5b;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.category-title {
  display: block;
  margin-top: 5rpx;
  color: #36251c;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 45rpx;
  font-weight: 700;
}

.category-dishes {
  padding-bottom: 5rpx;
  color: #a38d7b;
  font-size: 22rpx;
  white-space: nowrap;
}

.dish-list {
  display: flex;
  flex-direction: column;
  gap: 22rpx;
}

.dish-card {
  padding: 27rpx 25rpx 22rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 28rpx;
  background: rgba(255, 253, 249, 0.97);
  box-shadow: 0 16rpx 42rpx -38rpx rgba(91, 54, 30, 0.45);
}

.dish-top {
  display: flex;
  gap: 21rpx;
}

.dish-visual {
  display: flex;
  width: 148rpx;
  height: 148rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 22rpx;
  color: #a65f39;
  background:
    radial-gradient(circle at 76% 28%, rgba(255, 255, 255, 0.55), transparent 25%),
    linear-gradient(145deg, #ffe4c8, #f8c193);
}

.dish-image {
  width: 100%;
  height: 100%;
}

.dish-initial {
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 63rpx;
  font-weight: 700;
}

.dish-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
}

.dish-title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 9rpx;
}

.dish-name {
  color: #38271b;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 35rpx;
  font-weight: 700;
  line-height: 1.35;
}

.recommend-tag {
  padding: 4rpx 10rpx;
  border-radius: 7rpx;
  color: #a54b23;
  background: #ffead7;
  font-size: 18rpx;
  line-height: 1.4;
}

.dish-desc {
  display: -webkit-box;
  overflow: hidden;
  margin-top: 9rpx;
  color: #948273;
  font-size: 23rpx;
  line-height: 1.65;
  -webkit-box-orient: vertical;
  line-clamp: 2;
  -webkit-line-clamp: 2;
}

.dish-price {
  margin-top: auto;
  padding-top: 8rpx;
  color: #aa4d24;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 34rpx;
  font-weight: 700;
}

.price-from {
  margin-left: 3rpx;
  color: #b49b88;
  font-family: 'PingFang SC', 'Microsoft YaHei', sans-serif;
  font-size: 20rpx;
  font-weight: 400;
}

.sku-list {
  display: flex;
  flex-direction: column;
  gap: 10rpx;
  margin-top: 22rpx;
  padding-top: 19rpx;
  border-top: 1rpx dashed #eaded1;
}

.sku-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15rpx;
  padding: 14rpx 17rpx;
  border-radius: 16rpx;
  background: #fbf3e9;
}

.sku-row.unavailable {
  background: #f8f2eb;
}

.sku-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 4rpx;
}

.sku-name {
  overflow: hidden;
  color: #6b4e3a;
  font-size: 25rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sku-meta {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8rpx 14rpx;
}

.sku-price {
  color: #a6542e;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 26rpx;
  font-weight: 700;
}

.sku-stock {
  color: #a28c7b;
  font-size: 20rpx;
}

.unavailable .sku-name,
.unavailable .sku-price {
  color: #aa9b8f;
}

.sku-controls {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 13rpx;
}

.stepper-button {
  display: flex;
  width: 53rpx;
  height: 53rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  font-size: 37rpx;
  font-weight: 400;
  line-height: 1;
}

.stepper-button.minus {
  border: 1rpx solid #d9c5b3;
  color: #765a46;
  background: #fffaf3;
}

.stepper-button.plus {
  color: #fffaf3;
  background: #d76b37;
  box-shadow: 0 6rpx 14rpx rgba(186, 85, 39, 0.2);
}

.stepper-button.disabled {
  color: #d2beb0;
  background: #f0e1d3;
  box-shadow: none;
}

.stepper-button.busy {
  opacity: 0.45;
}

.stepper-value {
  min-width: 27rpx;
  color: #463123;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 28rpx;
  font-weight: 700;
  text-align: center;
}

.sold-out-label {
  padding: 5rpx 12rpx;
  border-radius: 999rpx;
  color: #988374;
  background: #eee4da;
  font-size: 21rpx;
}

.empty-dishes {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 8rpx;
  padding: 80rpx 20rpx;
  border: 1rpx dashed #e4d5c3;
  border-radius: 24rpx;
}

.empty-title {
  color: #6e5746;
  font-size: 29rpx;
  font-weight: 600;
}

.empty-desc {
  color: #aa9686;
  font-size: 24rpx;
}

.state-panel {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 15rpx;
  margin: 65rpx 28rpx;
  padding: 65rpx 30rpx;
  border: 1rpx dashed #e4d5c3;
  border-radius: 28rpx;
  color: #917c6d;
  background: rgba(255, 253, 249, 0.72);
  text-align: center;
}

.state-mark {
  display: flex;
  width: 92rpx;
  height: 92rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #b77d56;
  background: #fff0e1;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 43rpx;
  font-weight: 700;
}

.state-title {
  color: #5d4737;
  font-size: 30rpx;
  font-weight: 600;
}

.state-desc {
  color: #a08b7a;
  font-size: 24rpx;
  line-height: 1.75;
}

.state-button {
  width: 260rpx;
  height: 75rpx;
  margin: 9rpx 0 0;
  padding: 0;
  border-radius: 999rpx;
  color: #fff8ef;
  background: #c45b2f;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 75rpx;
}

.state-button::after {
  border: 0;
}

.state-button.ghost {
  margin-top: 0;
  color: #9a6c4e;
  background: #fff5e9;
}

.cart-dock {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 20;
  padding: 0 25rpx 22rpx;
  padding-bottom: calc(22rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(22rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(22rpx + var(--safe-area-bottom, 0px));
  box-sizing: border-box;
}

.cart-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  min-height: 111rpx;
  padding: 15rpx 16rpx 15rpx 25rpx;
  border-radius: 34rpx;
  color: #fff8ef;
  background: #2f2118;
  box-shadow: 0 18rpx 44rpx -15rpx rgba(49, 30, 16, 0.5);
  box-sizing: border-box;
}

.cart-summary {
  display: flex;
  min-width: 0;
  flex: 1;
  align-items: center;
  gap: 17rpx;
}

.cart-icon {
  position: relative;
  display: flex;
  width: 70rpx;
  height: 70rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 23rpx;
  color: #4d2c19;
  background: linear-gradient(140deg, #ffd39d, #f1a260);
}

.cart-icon-glyph {
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 34rpx;
  font-weight: 700;
}

.cart-badge {
  position: absolute;
  top: -11rpx;
  right: -13rpx;
  display: flex;
  min-width: 33rpx;
  height: 33rpx;
  align-items: center;
  justify-content: center;
  padding: 0 7rpx;
  border: 3rpx solid #2f2118;
  border-radius: 999rpx;
  color: #fff9f2;
  background: #e5733d;
  font-size: 19rpx;
  line-height: 1;
  box-sizing: border-box;
}

.cart-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 3rpx;
}

.cart-total {
  color: #fff8ef;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 32rpx;
  font-weight: 700;
  line-height: 1.25;
}

.cart-empty-title {
  color: #e8d6c5;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 1.25;
}

.cart-note {
  overflow: hidden;
  color: #bda58f;
  font-size: 20rpx;
  line-height: 1.3;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.checkout-button {
  flex: 0 0 auto;
  height: 79rpx;
  margin: 0;
  padding: 0 32rpx;
  border-radius: 23rpx;
  color: #fffaf4;
  background: linear-gradient(135deg, #e07a40, #c45a2a);
  font-size: 27rpx;
  font-weight: 600;
  line-height: 79rpx;
}

.checkout-button::after {
  border: 0;
}

.checkout-button[disabled] {
  color: #b8a99d;
  background: #534438;
}

.cart-bar.empty .checkout-button {
  color: #b8a99d;
  background: #534438;
}
</style>
