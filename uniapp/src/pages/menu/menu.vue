<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { fetchCart, removeCartItem, setCartItem } from '@/api/cart'
import { fetchMenu } from '@/api/menu'
import { ApiRequestError } from '@/api/request'
import { useSafeArea } from '@/composables/useSafeArea'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type {
  CartSummary,
  MenuData,
  MenuDish,
  MenuSku,
} from '@/types/customer'
import { formatPrice } from '@/utils/format'
import { switchTab } from '@/utils/navigate'

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars, insets } = useSafeArea()
/** 抬高购物车 dock，避开原生 tabBar（约 100rpx）与底部安全区。 */
const cartDockStyle = computed(() => {
  const tabBarPx = typeof uni.upx2px === 'function' ? uni.upx2px(100) : 50
  const padPx = typeof uni.upx2px === 'function' ? uni.upx2px(16) : 8

  return {
    bottom: `${Math.round(tabBarPx)}px`,
    paddingBottom: `${Math.round(padPx + insets.value.bottom)}px`,
  }
})
const menu = ref<MenuData | null>(null)
const loading = ref(false)
const errorMessage = ref('')
const activeCategoryId = ref<number | null>(null)
const cart = ref<CartSummary | null>(null)
const updatingSkuId = ref<number | null>(null)
const keyword = ref('')

const activeCategory = computed(
  () =>
    menu.value?.categories.find((item) => item.id === activeCategoryId.value)
    ?? menu.value?.categories[0]
    ?? null,
)

const filteredDishes = computed(() => {
  const dishes = activeCategory.value?.dishes ?? []
  const q = keyword.value.trim().toLowerCase()

  if (!q) {
    return dishes
  }

  return dishes.filter((dish) => dish.name.toLowerCase().includes(q)
    || (dish.description || '').toLowerCase().includes(q))
})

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
  switchTab('/pages/index/index')
}

function goOrders() {
  switchTab('/pages/orders/orders')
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

function primarySku(dish: MenuDish): MenuSku | null {
  return dish.skus.find((sku) => sku.available && !sku.sold_out) ?? dish.skus[0] ?? null
}

function quantityOfDish(dish: MenuDish): number {
  return dish.skus.reduce((sum, sku) => sum + quantityOf(sku.id), 0)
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
    menu.value = null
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

async function quickAdd(dish: MenuDish) {
  const sku = primarySku(dish)

  if (!sku) {
    uni.showToast({ title: '暂无可用规格', icon: 'none' })
    return
  }

  if (dish.skus.length > 1) {
    // 多规格：点加号仍加默认规格；数量步进展示在行内
  }

  await incrementSku(sku)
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

  if (!dining.hasContext) {
    errorMessage.value = '还没有桌码信息，请先扫码进入门店'
    menu.value = null
    return
  }

  if (menu.value) {
    void loadMenu(false)
  } else {
    void loadMenu()
  }
})

onPullDownRefresh(() => {
  void loadMenu(false)
})
</script>

<template>
  <view class="menu-page" :style="safeAreaVars">
    <view class="top-bar">
      <view class="store-line" @click="goHome">
        <text class="pickup-tag">{{ dining.hasTable ? '堂食' : '自提' }}</text>
        <text class="store-name">
          {{ menu?.store.name || dining.context.storeName || '好食光门店' }}
        </text>
        <SavorIcon name="chevron" variant="bare" size="xs" tone="muted" />
      </view>
      <view class="search-box">
        <SavorIcon name="search" tone="brand" size="sm" />
        <input
          v-model="keyword"
          class="search-input"
          type="text"
          confirm-type="search"
          placeholder="搜一搜想吃的"
        />
      </view>
      <view class="meta-line">
        <text class="meta-status">
          {{ dining.hasTable ? `${dining.context.tableNo} 桌` : '到店取餐' }}
        </text>
        <view class="meta-actions">
          <text class="meta-link" @click="goCoupons">领券</text>
          <view class="meta-sep"></view>
          <text class="meta-link" @click="goOrders">订单</text>
        </view>
      </view>
    </view>

    <view v-if="loading && !menu" class="state-panel">正在准备今日菜单…</view>
    <view v-else-if="errorMessage && !menu" class="state-panel">
      <text class="state-title">{{ errorMessage }}</text>
      <button v-if="dining.hasContext" class="state-button" @click="loadMenu()">重新加载</button>
      <button class="state-button" :class="{ ghost: dining.hasContext }" @click="goHome">
        {{ dining.hasContext ? '返回首页' : '去首页扫码' }}
      </button>
    </view>
    <view v-else-if="menu && menu.categories.length === 0" class="state-panel">
      <text class="state-title">菜单正在准备中</text>
      <button class="state-button" @click="loadMenu()">刷新菜单</button>
    </view>

    <view v-else-if="menu && activeCategory" class="menu-shell">
      <scroll-view scroll-y class="side-nav" :show-scrollbar="false">
        <view
          v-for="category in menu.categories"
          :key="category.id"
          class="side-item"
          :class="{ active: activeCategory.id === category.id }"
          @click="selectCategory(category.id)"
        >
          <text>{{ category.name }}</text>
        </view>
      </scroll-view>

      <scroll-view scroll-y class="dish-pane" :show-scrollbar="false">
        <view class="banner">
          <text class="banner-kicker">{{ activeCategory.name }}</text>
          <text class="banner-title">精选好味 · 现点现做</text>
        </view>

        <view v-if="filteredDishes.length === 0" class="empty-dishes">没有匹配的菜品</view>

        <view
          v-for="dish in filteredDishes"
          :key="dish.id"
          class="dish-row"
        >
          <view class="dish-thumb">
            <image
              v-if="dish.cover_url"
              class="dish-image"
              :src="dish.cover_url"
              mode="aspectFill"
            />
            <text v-else class="dish-initial">{{ dishInitial(dish) }}</text>
          </view>
          <view class="dish-body">
            <view class="dish-name-row">
              <text class="dish-name">{{ dish.name }}</text>
              <text v-if="dish.is_recommend" class="tag">推荐</text>
            </view>
            <text class="dish-desc">{{ dish.description || '新鲜现做，口味扎实' }}</text>
            <view class="dish-foot">
              <text class="dish-price">
                <text class="yen">¥</text>{{ dish.price }}
              </text>
              <view class="qty-box">
                <template v-if="quantityOfDish(dish) > 0 && dish.skus.length === 1">
                  <view
                    class="circle-btn minus"
                    @click="decrementSku(dish.skus[0])"
                  >
                    <SavorIcon name="minus" variant="bare" size="xs" tone="current" />
                  </view>
                  <text class="qty">{{ quantityOfDish(dish) }}</text>
                </template>
                <view
                  class="circle-btn plus"
                  :class="{ disabled: !primarySku(dish) || plusDisabled(primarySku(dish)!) }"
                  @click="quickAdd(dish)"
                >
                  <SavorIcon name="plus" variant="bare" size="xs" tone="current" />
                </view>
              </view>
            </view>

            <view v-if="dish.skus.length > 1" class="sku-list">
              <view
                v-for="sku in dish.skus"
                :key="sku.id"
                class="sku-row"
              >
                <text class="sku-name">{{ sku.spec_name }} · {{ formatPrice(sku.price) }}</text>
                <view class="qty-box compact">
                  <template v-if="quantityOf(sku.id) > 0">
                    <view class="circle-btn minus sm" @click="decrementSku(sku)">
                      <SavorIcon name="minus" variant="bare" size="xs" tone="current" />
                    </view>
                    <text class="qty">{{ quantityOf(sku.id) }}</text>
                  </template>
                  <view
                    class="circle-btn plus sm"
                    :class="{ disabled: plusDisabled(sku) }"
                    @click="incrementSku(sku)"
                  >
                    <SavorIcon name="plus" variant="bare" size="xs" tone="current" />
                  </view>
                </view>
              </view>
            </view>
          </view>
        </view>
        <view class="pane-spacer"></view>
      </scroll-view>
    </view>

    <view v-if="menu" class="cart-dock" :style="cartDockStyle">
      <view class="cart-bar">
        <view class="cart-left">
          <view class="cart-bubble">
            <SavorIcon name="cart" tone="plain" size="sm" />
            <text v-if="totalQuantity > 0" class="cart-badge">{{ totalQuantity }}</text>
          </view>
          <view>
            <text v-if="totalQuantity > 0" class="cart-total">¥{{ totalAmount }}</text>
            <text v-else class="cart-empty">未选购商品</text>
          </view>
        </view>
        <button class="checkout-btn" :disabled="!canCheckout" @click="goCheckout">
          去结算
        </button>
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.menu-page {
  display: flex;
  height: 100vh;
  flex-direction: column;
  background: #f5f5f5;
  box-sizing: border-box;
}

.top-bar {
  padding: 20rpx 24rpx 18rpx;
  background: #fff;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.03);
}

.store-line {
  display: flex;
  align-items: center;
  gap: 12rpx;
}

.pickup-tag {
  padding: 6rpx 14rpx;
  border-radius: 8rpx;
  color: #fff;
  background: #e60012;
  font-size: 20rpx;
  font-weight: 600;
}

.store-name {
  overflow: hidden;
  color: #1a1a1a;
  font-size: 32rpx;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}


.search-box {
  display: flex;
  align-items: center;
  gap: 12rpx;
  height: 76rpx;
  margin-top: 18rpx;
  padding: 0 18rpx 0 14rpx;
  border-radius: 999rpx;
  background: #f5f5f5;
}

.search-input {
  flex: 1;
  height: 76rpx;
  font-size: 28rpx;
}

.meta-line {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 18rpx;
}

.meta-status {
  color: #595959;
  font-size: 26rpx;
}

.meta-actions {
  display: flex;
  align-items: center;
  gap: 10rpx;
}

.meta-sep {
  width: 6rpx;
  height: 6rpx;
  border-radius: 50%;
  background: #d0d0d0;
}

.meta-link {
  color: #e60012;
  font-size: 26rpx;
  font-weight: 600;
}

.menu-shell {
  display: flex;
  min-height: 0;
  flex: 1;
}

.side-nav {
  width: 176rpx;
  height: 100%;
  background: #f5f5f5;
}

.side-item {
  position: relative;
  padding: 38rpx 14rpx;
  color: #666;
  font-size: 26rpx;
  text-align: center;
  line-height: 1.35;
}

.side-item.active {
  color: #1a1a1a;
  background: #fff;
  font-weight: 700;
}

.side-item.active::before {
  position: absolute;
  top: 26rpx;
  bottom: 26rpx;
  left: 0;
  width: 8rpx;
  border-radius: 0 8rpx 8rpx 0;
  background: #e60012;
  content: '';
}

.dish-pane {
  flex: 1;
  height: 100%;
  padding: 0 20rpx;
  background: #fff;
  border-radius: 24rpx 0 0 0;
  box-sizing: border-box;
}

.banner {
  margin: 16rpx 0 8rpx;
  padding: 28rpx;
  border-radius: 20rpx;
  color: #fff;
  background: linear-gradient(135deg, #c40010, #e60012 45%, #ff7a45);
  box-shadow: 0 8rpx 20rpx rgba(230, 0, 18, 0.16);
}

.banner-kicker {
  display: block;
  font-size: 22rpx;
  opacity: 0.9;
}

.banner-title {
  display: block;
  margin-top: 8rpx;
  font-size: 32rpx;
  font-weight: 800;
}

.dish-row {
  display: flex;
  gap: 22rpx;
  padding: 32rpx 0;
  border-bottom: 1rpx solid #f0f0f0;
}

.dish-thumb {
  display: flex;
  width: 148rpx;
  height: 148rpx;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 24rpx;
  background: linear-gradient(145deg, #fff5f5, #ffe8e8);
}

.dish-image {
  width: 100%;
  height: 100%;
}

.dish-initial {
  color: #e60012;
  font-size: 48rpx;
  font-weight: 800;
}

.dish-body {
  min-width: 0;
  flex: 1;
}

.dish-name-row {
  display: flex;
  align-items: center;
  gap: 10rpx;
}

.dish-name {
  color: #1a1a1a;
  font-size: 32rpx;
  font-weight: 700;
}

.tag {
  padding: 2rpx 10rpx;
  border-radius: 6rpx;
  color: #8a5a2b;
  background: #f3e6d4;
  font-size: 18rpx;
}

.dish-desc {
  display: -webkit-box;
  margin-top: 10rpx;
  overflow: hidden;
  color: #8c8c8c;
  font-size: 24rpx;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 1;
  line-clamp: 1;
}

.dish-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 16rpx;
}

.dish-price {
  color: #e60012;
  font-size: 36rpx;
  font-weight: 800;
}

.yen {
  margin-right: 2rpx;
  font-size: 24rpx;
  font-weight: 700;
}

.qty-box {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.qty-box.compact {
  gap: 10rpx;
}

.circle-btn {
  display: flex;
  width: 48rpx;
  height: 48rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #fff;
  background: #e60012;
  line-height: 1;
}

.circle-btn.sm {
  width: 40rpx;
  height: 40rpx;
}

.circle-btn.minus {
  color: #e60012;
  background: #fff;
  border: 2rpx solid #e60012;
  box-sizing: border-box;
}

.circle-btn.disabled {
  opacity: 0.35;
}

.qty {
  min-width: 28rpx;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
  text-align: center;
}

.sku-list {
  margin-top: 12rpx;
  padding-top: 8rpx;
}

.sku-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
  padding: 8rpx 0;
}

.sku-name {
  color: #666;
  font-size: 22rpx;
}

.pane-spacer {
  height: 300rpx;
}

.cart-dock {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 20;
  padding: 0 24rpx 16rpx;
  pointer-events: none;
  box-sizing: border-box;
}

.cart-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 104rpx;
  padding: 12rpx 12rpx 12rpx 20rpx;
  border-radius: 999rpx;
  background: #1a1a1a;
  box-shadow: var(--savor-shadow-strong);
  pointer-events: auto;
}

.cart-left {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.cart-bubble {
  position: relative;
  display: flex;
  width: 76rpx;
  height: 76rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #fff;
  background: #e60012;
  box-shadow: 0 6rpx 16rpx rgba(230, 0, 18, 0.35);
}

.cart-badge {
  position: absolute;
  top: -4rpx;
  right: -4rpx;
  min-width: 32rpx;
  padding: 0 8rpx;
  border-radius: 999rpx;
  color: #e60012;
  background: #fff;
  font-size: 18rpx;
  font-weight: 700;
  line-height: 32rpx;
  text-align: center;
}

.cart-total {
  color: #fff;
  font-size: 34rpx;
  font-weight: 800;
}

.cart-empty {
  color: rgba(255, 255, 255, 0.65);
  font-size: 26rpx;
}

.checkout-btn {
  height: 80rpx;
  margin: 0;
  padding: 0 42rpx;
  border-radius: 999rpx;
  color: #fff;
  background: #e60012;
  font-size: 28rpx;
  font-weight: 700;
  line-height: 80rpx;
}

.checkout-btn::after {
  border: 0;
}

.checkout-btn[disabled] {
  opacity: 0.45;
}

.state-panel {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 16rpx;
  padding: 48rpx;
}

.state-title {
  color: #1a1a1a;
  font-size: 32rpx;
  font-weight: 700;
  text-align: center;
  line-height: 1.5;
}

.state-button {
  width: 320rpx;
  height: 76rpx;
  margin: 8rpx 0 0;
  border-radius: 999rpx;
  color: #fff;
  background: #e60012;
  font-size: 28rpx;
  line-height: 76rpx;
}

.state-button.ghost {
  color: #e60012;
  background: #fff;
  border: 1rpx solid #e60012;
}

.state-button::after {
  border: 0;
}

.empty-dishes {
  padding: 48rpx 0;
  color: #8c8c8c;
  text-align: center;
}
</style>
