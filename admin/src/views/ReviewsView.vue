<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChatDotRound, StarFilled } from '@element-plus/icons-vue'
import {
  ElAvatar,
  ElButton,
  ElDialog,
  ElIcon,
  ElImage,
  ElInput,
  ElMessage,
  ElPagination,
  ElScrollbar,
} from 'element-plus'
import {
  fetchStoreReviews,
  replyStoreReview,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreReview } from '@/types/admin'
import { formatDateTime } from '@/utils/format'

const auth = useAuthStore()
const reviews = ref<StoreReview[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 10
const averageRating = ref<number | null>(null)
const ratingFilter = ref<number | null>(null)
const loading = ref(false)
const errorMessage = ref('')
const replyDialogVisible = ref(false)
const replyingReview = ref<StoreReview | null>(null)
const replyText = ref('')
const replying = ref(false)

const ratingTabs = [
  { label: '全部评价', value: null },
  { label: '5 星', value: 5 },
  { label: '4 星', value: 4 },
  { label: '3 星', value: 3 },
  { label: '2 星', value: 2 },
  { label: '1 星', value: 1 },
] as const
const activeTabIndex = computed(() =>
  Math.max(0, ratingTabs.findIndex((tab) => tab.value === ratingFilter.value)),
)
const averageText = computed(() =>
  averageRating.value === null ? '暂无评分' : averageRating.value.toFixed(2),
)

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreReviews(storeId, {
      page: page.value,
      per_page: perPage,
      ...(ratingFilter.value !== null ? { rating: ratingFilter.value } : {}),
    })
    reviews.value = result.items
    total.value = result.total
    averageRating.value = result.average_rating
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '评价列表加载失败'
  } finally {
    loading.value = false
  }
}

function changeRatingFilter(value: number | null) {
  if (ratingFilter.value === value) {
    return
  }

  ratingFilter.value = value
  page.value = 1
  reviews.value = []
  void load()
}

function changePage(nextPage: number) {
  page.value = nextPage
  void load()
}

function openReply(review: StoreReview) {
  replyingReview.value = review
  replyText.value = review.reply ?? ''
  replyDialogVisible.value = true
}

async function submitReply() {
  if (replying.value || !replyingReview.value) {
    return
  }

  const reply = replyText.value.trim()
  if (!reply) {
    ElMessage.warning('请输入回复内容')
    return
  }

  replying.value = true

  try {
    await replyStoreReview(replyingReview.value.id, reply)
    ElMessage.success('评价回复已保存')
    replyDialogVisible.value = false
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '回复保存失败')
  } finally {
    replying.value = false
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    page.value = 1
    ratingFilter.value = null
    reviews.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="reviews-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">CUSTOMER VOICE / REVIEWS</p>
        <h2>评价管理</h2>
        <p class="heading-desc">查看顾客对菜品与服务的真实反馈，及时回复维护门店口碑。</p>
      </div>
      <el-button class="refresh-button" :loading="loading" @click="load">刷新</el-button>
    </section>

    <section class="rating-summary">
      <div class="average-block">
        <span class="average-number">{{ averageText }}</span>
        <div>
          <div class="summary-stars">
            <el-icon
              v-for="star in 5"
              :key="star"
              :size="18"
              :class="{ active: averageRating !== null && star <= Math.round(averageRating) }"
            >
              <StarFilled />
            </el-icon>
          </div>
          <p class="summary-label">本店平均评分</p>
        </div>
      </div>
      <div class="summary-note">
        <p>顾客提交评价后会在订单详情中看到商家回复。</p>
        <p>评分统计基于全部门店评价，不随下方筛选变化。</p>
      </div>
    </section>

    <div class="filter-row">
      <div
        class="status-tabs"
        role="tablist"
        aria-label="评价星级筛选"
        :style="{ '--tab-count': ratingTabs.length, '--tab-active': activeTabIndex }"
      >
        <button
          v-for="tab in ratingTabs"
          :key="String(tab.value)"
          type="button"
          role="tab"
          class="status-tab"
          :class="{ active: ratingFilter === tab.value }"
          :aria-selected="ratingFilter === tab.value"
          @click="changeRatingFilter(tab.value)"
        >
          {{ tab.label }}
        </button>
      </div>
      <span class="total-note">共 {{ total }} 条评价</span>
    </div>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div class="list-shell">
      <Transition name="list-state" mode="out-in">
        <div v-if="loading && reviews.length === 0" key="loading" class="state-panel">
          正在读取评价…
        </div>
        <div v-else-if="reviews.length === 0" key="empty" class="state-panel">
          <span class="state-mark" aria-hidden="true"><el-icon :size="22"><ChatDotRound /></el-icon></span>
          <strong>还没有符合条件的评价</strong>
          <p>顾客在订单完成后可以给出星级评分与文字评价。</p>
        </div>
        <div v-else key="list" v-loading="loading" class="review-list">
          <article v-for="review in reviews" :key="review.id" class="review-card">
            <div class="review-top">
              <div class="reviewer">
                <el-avatar :size="40" :src="review.user.avatar_url || undefined">
                  {{ review.user.nickname.slice(0, 1) }}
                </el-avatar>
                <div>
                  <strong>{{ review.user.nickname }}</strong>
                  <p class="review-meta">
                    订单 {{ review.order_no || '—' }} · {{ review.created_at ? formatDateTime(review.created_at) : '—' }}
                  </p>
                </div>
              </div>
              <div class="review-stars">
                <el-icon
                  v-for="star in 5"
                  :key="star"
                  :size="16"
                  :class="{ active: star <= review.rating }"
                >
                  <StarFilled />
                </el-icon>
                <span class="rating-number">{{ review.rating }}.0</span>
              </div>
            </div>
            <p v-if="review.content" class="review-content">{{ review.content }}</p>
            <p v-else class="review-content muted">顾客只留下了星级评分。</p>
            <div v-if="review.images.length > 0" class="review-images">
              <el-image
                v-for="(image, index) in review.images"
                :key="`${review.id}-${index}`"
                :src="image"
                :preview-src-list="review.images"
                fit="cover"
                class="review-image"
              />
            </div>
            <div v-if="review.reply" class="reply-block">
              <p class="reply-heading">商家回复 <span v-if="review.replied_at">{{ formatDateTime(review.replied_at) }}</span></p>
              <p class="reply-content">{{ review.reply }}</p>
              <el-button size="small" @click="openReply(review)">修改回复</el-button>
            </div>
            <div v-else class="reply-block empty">
              <p class="reply-heading">尚未回复</p>
              <el-button size="small" type="primary" plain @click="openReply(review)">回复评价</el-button>
            </div>
          </article>

          <div v-if="total > perPage" class="pagination-row">
            <el-pagination
              background
              layout="prev, pager, next"
              :current-page="page"
              :page-size="perPage"
              :total="total"
              @current-change="changePage"
            />
          </div>
        </div>
      </Transition>
    </div>

    <el-dialog
      v-model="replyDialogVisible"
      title="回复评价"
      width="min(560px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <template v-if="replyingReview">
          <div class="dialog-review">
            <div class="review-stars">
              <el-icon
                v-for="star in 5"
                :key="star"
                :size="16"
                :class="{ active: star <= replyingReview.rating }"
              >
                <StarFilled />
              </el-icon>
            </div>
            <p>{{ replyingReview.content || '顾客只留下了星级评分。' }}</p>
          </div>
          <el-input
            v-model="replyText"
            type="textarea"
            :rows="5"
            maxlength="1000"
            show-word-limit
            placeholder="感谢顾客反馈，或说明改进措施…"
          />
        </template>
      </el-scrollbar>
      <template #footer>
        <el-button @click="replyDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="replying" @click="submitReply">保存回复</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.reviews-page {
  display: grid;
  gap: var(--space-5);
}

.page-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-5);
}

.page-heading h2 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

.rating-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-6);
  padding: var(--space-5) var(--space-6);
  border: 1px solid var(--line);
  border-radius: 16px;
  background:
  radial-gradient(circle at 0 0, rgba(180, 83, 9, 0.1), transparent 35%),
    var(--surface);
}

.average-block {
  display: flex;
  align-items: center;
  gap: var(--space-4);
}

.average-number {
  color: var(--danger);
  font-family: var(--font-sans);
  font-size: 47px;
  font-weight: 700;
  line-height: 1;
}

.summary-stars,
.review-stars {
  display: flex;
  align-items: center;
  gap: 3px;
}

.summary-stars .el-icon,
.review-stars .el-icon {
  color: var(--line);
}

.summary-stars .el-icon.active,
.review-stars .el-icon.active {
  color: var(--accent);
}

.summary-label {
  margin: var(--space-1) 0 0;
  color: var(--ink-muted);
  font-size: 12px;
}

.summary-note p {
  margin: 2px 0;
  color: var(--ink-muted);
  font-size: 12px;
  line-height: 1.75;
}

.filter-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
}

.total-note {
  color: var(--ink-muted);
  font-size: 12px;
  white-space: nowrap;
}

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.list-shell {
  min-height: 280px;
}

.list-state-enter-active,
.list-state-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s ease;
}

.list-state-enter-from,
.list-state-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

.state-panel {
  display: grid;
  min-height: 280px;
  align-content: center;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-10) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
  box-sizing: border-box;
}

.state-mark {
  display: grid;
  width: 50px;
  height: 50px;
  place-items: center;
  border-radius: 50%;
  color: var(--ink-muted);
  background: var(--brand-soft);
}

.state-panel strong {
  color: var(--ink-soft);
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
}

.review-list {
  display: grid;
  gap: var(--space-3);
}

.review-card {
  padding: var(--space-5) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: var(--shadow-sm);
}

.review-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
}

.reviewer {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.reviewer strong {
  color: var(--ink);
  font-size: 13px;
}

.review-meta {
  margin: var(--space-1) 0 0;
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.rating-number {
  margin-left: var(--space-1);
  color: var(--accent);
  font-family: var(--font-sans);
  font-size: 16px;
  font-weight: 700;
}

.review-content {
  margin: var(--space-4) 0 0;
  color: var(--ink-soft);
  font-size: 14px;
  line-height: 1.8;
  white-space: pre-wrap;
}

.review-content.muted {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.review-images {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-top: var(--space-3);
}

.review-image {
  width: 72px;
  height: 72px;
  border-radius: 8px;
  overflow: hidden;
}

.reply-block {
  margin-top: var(--space-4);
  padding: var(--space-3) var(--space-3);
  border-left: 2px solid var(--accent);
  border-radius: 0 9px 9px 0;
  background: var(--brand-soft);
}

.reply-block.empty {
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-left-color: var(--line-strong);
  background: var(--paper);
}

.reply-heading {
  margin: 0;
  color: var(--danger);
  font-size: 12px;
  font-weight: 600;
}

.reply-heading span {
  margin-left: var(--space-1);
  color: var(--ink-muted);
  font-weight: 400;
}

.reply-content {
  margin: var(--space-1) 0 var(--space-2);
  color: var(--ink-soft);
  font-size: 12px;
  line-height: 1.75;
  white-space: pre-wrap;
}

.pagination-row {
  display: flex;
  justify-content: flex-end;
  padding-top: var(--space-1);
}

.dialog-review {
  margin-bottom: var(--space-3);
  padding: var(--space-3) var(--space-3);
  border-radius: 10px;
  background: var(--accent-soft);
}

.dialog-review p {
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

@media (prefers-reduced-motion: reduce) {
  .list-state-enter-active,
  .list-state-leave-active {
    transition: none;
  }
}

@media (max-width: 700px) {
  .page-heading,
  .rating-summary,
  .filter-row {
    align-items: flex-start;
    flex-direction: column;
  }

  .review-top {
    flex-direction: column;
  }
}
</style>
