<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { ArrowRight, Dish, Plus } from '@element-plus/icons-vue'
import {
  ElButton,
  ElDialog,
  ElForm,
  ElFormItem,
  ElIcon,
  ElInput,
  ElInputNumber,
  ElMessage,
  ElMessageBox,
  ElOption,
  ElScrollbar,
  ElSelect,
  ElSwitch,
} from 'element-plus'
import {
  createStoreCategory,
  createStoreDish,
  createStoreSku,
  deleteStoreCategory,
  deleteStoreDish,
  deleteStoreSku,
  fetchStoreMenu,
  updateStoreCategory,
  updateStoreDish,
  updateStoreSku,
} from '@/api/admin'
import ImageUploadField from '@/components/ImageUploadField.vue'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type {
  AdminMenuCategory,
  CreateDishPayload,
  MenuDish,
  MenuSku,
  StoreMenuAdmin,
  UpdateDishPayload,
} from '@/types/admin'
import {
  formatCentsToYuan,
  formatMoney,
  formatYuanToCents,
} from '@/utils/format'

interface DishFormState {
  category_id: number | undefined
  name: string
  description: string
  cover_url: string
  priceYuan: number | undefined
  is_recommend: boolean
  status: number
  sort: number | undefined
  sku_spec_name: string
  sku_priceYuan: number | undefined
  sku_stock: number | undefined
}

interface SkuFormState {
  spec_name: string
  priceYuan: number | undefined
  stock: number | undefined
  sold_out: boolean
  status: number
}

const auth = useAuthStore()
const menu = ref<StoreMenuAdmin | null>(null)
const loading = ref(false)
const errorMessage = ref('')
const selectedCategoryId = ref<number | null>(null)

const selectedCategory = computed<AdminMenuCategory | null>(() =>
  menu.value?.categories.find((category) => category.id === selectedCategoryId.value)
  ?? menu.value?.categories[0]
  ?? null,
)

const dishDialogVisible = ref(false)
const editingDish = ref<MenuDish | null>(null)
const dishSubmitting = ref(false)
const dishForm = reactive<DishFormState>({
  category_id: undefined,
  name: '',
  description: '',
  cover_url: '',
  priceYuan: 0,
  is_recommend: false,
  status: 1,
  sort: 0,
  sku_spec_name: '默认',
  sku_priceYuan: 0,
  sku_stock: -1,
})

const skuDialogVisible = ref(false)
const skuDish = ref<MenuDish | null>(null)
const editingSku = ref<MenuSku | null>(null)
const skuSubmitting = ref(false)
const skuForm = reactive<SkuFormState>({
  spec_name: '',
  priceYuan: undefined,
  stock: -1,
  sold_out: false,
  status: 1,
})

function isDialogCancel(error: unknown): boolean {
  return error === 'cancel' || error === 'close'
}

function showError(error: unknown, fallback: string) {
  if (isDialogCancel(error)) {
    return
  }

  ElMessage.error(error instanceof ApiError ? error.message : fallback)
}

async function promptCategoryName(title: string, initialValue = ''): Promise<string | null> {
  try {
    const result = await ElMessageBox.prompt('请输入分类名称', title, {
      confirmButtonText: '保存',
      cancelButtonText: '取消',
      closeOnClickModal: false,
      inputValue: initialValue,
      inputPlaceholder: '例如：招牌主食',
      inputValidator: (value: string) => {
        const text = value.trim()
        return text.length >= 1 && text.length <= 50 ? true : '分类名称需为 1–50 个字符'
      },
    })

    return result.value.trim()
  } catch (error) {
    if (isDialogCancel(error)) {
      return null
    }

    throw error
  }
}

async function confirmDelete(message: string, title: string): Promise<boolean> {
  try {
    await ElMessageBox.confirm(message, title, {
      confirmButtonText: '删除',
      cancelButtonText: '取消',
      type: 'warning',
    })
    return true
  } catch (error) {
    if (isDialogCancel(error)) {
      return false
    }

    throw error
  }
}

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreMenu(storeId)
    menu.value = result

    if (!result.categories.some((category) => category.id === selectedCategoryId.value)) {
      selectedCategoryId.value = result.categories[0]?.id ?? null
    }
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '菜单加载失败'
  } finally {
    loading.value = false
  }
}

function selectCategory(categoryId: number) {
  selectedCategoryId.value = categoryId
}

async function addCategory() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  try {
    const name = await promptCategoryName('新增分类')
    if (!name) {
      return
    }

    const created = await createStoreCategory({
      store_id: storeId,
      name,
      sort: (menu.value?.categories.length ?? 0) + 1,
      status: 1,
    })
    selectedCategoryId.value = created.id
    ElMessage.success('分类已创建')
    await load()
  } catch (error) {
    showError(error, '分类创建失败')
  }
}

async function renameCategory(category: AdminMenuCategory) {
  try {
    const name = await promptCategoryName('重命名分类', category.name)
    if (!name || name === category.name) {
      return
    }

    await updateStoreCategory(category.id, { name })
    ElMessage.success('分类已重命名')
    await load()
  } catch (error) {
    showError(error, '分类更新失败')
  }
}

async function toggleCategory(category: AdminMenuCategory) {
  try {
    const nextStatus = category.status === 1 ? 0 : 1
    await updateStoreCategory(category.id, { status: nextStatus })
    ElMessage.success(nextStatus === 1 ? '分类已启用' : '分类已停用')
    await load()
  } catch (error) {
    showError(error, '分类状态更新失败')
  }
}

async function removeCategory(category: AdminMenuCategory) {
  try {
    const confirmed = await confirmDelete(
      `确定删除分类「${category.name}」吗？分类下还有菜品时无法删除。`,
      '删除分类',
    )
    if (!confirmed) {
      return
    }

    await deleteStoreCategory(category.id)
    if (selectedCategoryId.value === category.id) {
      selectedCategoryId.value = null
    }
    ElMessage.success('分类已删除')
    await load()
  } catch (error) {
    showError(error, '分类删除失败')
  }
}

function renameSelectedCategory() {
  if (selectedCategory.value) {
    void renameCategory(selectedCategory.value)
  }
}

function toggleSelectedCategory() {
  if (selectedCategory.value) {
    void toggleCategory(selectedCategory.value)
  }
}

function removeSelectedCategory() {
  if (selectedCategory.value) {
    void removeCategory(selectedCategory.value)
  }
}

function openCreateDish() {
  const category = selectedCategory.value
  if (!category) {
    ElMessage.warning('请先创建并选择一个分类')
    return
  }

  editingDish.value = null
  Object.assign(dishForm, {
    category_id: category.id,
    name: '',
    description: '',
    cover_url: '',
    priceYuan: 0,
    is_recommend: false,
    status: 1,
    sort: 0,
    sku_spec_name: '默认',
    sku_priceYuan: 0,
    sku_stock: -1,
  })
  dishDialogVisible.value = true
}

function openEditDish(dish: MenuDish) {
  editingDish.value = dish
  Object.assign(dishForm, {
    category_id: dish.category_id,
    name: dish.name,
    description: dish.description ?? '',
    cover_url: dish.cover_url ?? '',
    priceYuan: formatCentsToYuan(dish.price),
    is_recommend: dish.is_recommend,
    status: dish.status,
    sort: dish.sort,
  })
  dishDialogVisible.value = true
}

async function saveDish() {
  if (dishSubmitting.value) {
    return
  }

  const storeId = auth.currentStoreId
  const name = dishForm.name.trim()
  const categoryId = dishForm.category_id

  if (!storeId) {
    return
  }

  if (!name) {
    ElMessage.warning('请输入菜品名称')
    return
  }

  if (!categoryId) {
    ElMessage.warning('请选择所属分类')
    return
  }

  const payload: UpdateDishPayload = {
    category_id: categoryId,
    name,
    description: dishForm.description.trim() || null,
    cover_url: dishForm.cover_url.trim() || null,
    price: formatYuanToCents(dishForm.priceYuan ?? 0),
    is_recommend: dishForm.is_recommend,
    status: dishForm.status,
    sort: dishForm.sort ?? 0,
  }
  dishSubmitting.value = true

  try {
    let saved: MenuDish

    if (editingDish.value) {
      saved = await updateStoreDish(editingDish.value.id, payload)
    } else {
      const createPayload: CreateDishPayload = {
        ...payload,
        store_id: storeId,
        category_id: categoryId,
        name,
        price: payload.price ?? 0,
        skus: [
          {
            spec_name: dishForm.sku_spec_name.trim() || '默认',
            price: formatYuanToCents(dishForm.sku_priceYuan ?? 0),
            stock: dishForm.sku_stock ?? -1,
          },
        ],
      }
      saved = await createStoreDish(createPayload)
    }

    ElMessage.success(editingDish.value ? '菜品已更新' : '菜品已创建')
    dishDialogVisible.value = false
    selectedCategoryId.value = saved.category_id
    await load()
  } catch (error) {
    showError(error, '保存菜品失败')
  } finally {
    dishSubmitting.value = false
  }
}

async function removeDish(dish: MenuDish) {
  try {
    const confirmed = await confirmDelete(
      `确定删除菜品「${dish.name}」及其全部规格吗？历史订单快照会保留。`,
      '删除菜品',
    )
    if (!confirmed) {
      return
    }

    await deleteStoreDish(dish.id)
    ElMessage.success('菜品已删除')
    await load()
  } catch (error) {
    showError(error, '菜品删除失败')
  }
}

function openCreateSku(dish: MenuDish) {
  skuDish.value = dish
  editingSku.value = null
  Object.assign(skuForm, {
    spec_name: '',
    priceYuan: formatCentsToYuan(dish.price),
    stock: -1,
    sold_out: false,
    status: 1,
  })
  skuDialogVisible.value = true
}

function openEditSku(dish: MenuDish, sku: MenuSku) {
  skuDish.value = dish
  editingSku.value = sku
  Object.assign(skuForm, {
    spec_name: sku.spec_name,
    priceYuan: formatCentsToYuan(sku.price),
    stock: sku.stock,
    sold_out: sku.sold_out,
    status: sku.status,
  })
  skuDialogVisible.value = true
}

async function saveSku() {
  if (skuSubmitting.value || !skuDish.value) {
    return
  }

  const specName = skuForm.spec_name.trim()
  if (!specName) {
    ElMessage.warning('请输入规格名称')
    return
  }

  skuSubmitting.value = true
  const payload = {
    spec_name: specName,
    price: formatYuanToCents(skuForm.priceYuan ?? 0),
    stock: skuForm.stock ?? -1,
    sold_out: skuForm.sold_out,
    status: skuForm.status,
  }

  try {
    if (editingSku.value) {
      await updateStoreSku(editingSku.value.id, payload)
    } else {
      await createStoreSku(skuDish.value.id, payload)
    }

    ElMessage.success(editingSku.value ? '规格已更新' : '规格已创建')
    skuDialogVisible.value = false
    await load()
  } catch (error) {
    showError(error, '保存规格失败')
  } finally {
    skuSubmitting.value = false
  }
}

async function removeSku(sku: MenuSku) {
  try {
    const confirmed = await confirmDelete(
      `确定删除规格「${sku.spec_name}」吗？菜品至少需要保留一个规格。`,
      '删除规格',
    )
    if (!confirmed) {
      return
    }

    await deleteStoreSku(sku.id)
    ElMessage.success('规格已删除')
    await load()
  } catch (error) {
    showError(error, '规格删除失败')
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    menu.value = null
    selectedCategoryId.value = null
    dishDialogVisible.value = false
    skuDialogVisible.value = false
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="menu-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">Catalog / MENU</p>
        <h2>菜单管理</h2>
        <p class="heading-desc">管理分类、菜品、规格、价格与库存；变更后顾客菜单缓存会自动刷新。</p>
      </div>
      <el-button class="refresh-button" :loading="loading" @click="load">刷新菜单</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="loading && !menu" class="state-panel">正在读取菜单…</div>
    <div v-else-if="menu && menu.categories.length === 0" class="state-panel large">
      <span class="state-mark" aria-hidden="true"><el-icon :size="22"><Dish /></el-icon></span>
      <strong>菜单还是空的</strong>
      <p>先创建一个分类，再往分类里添加菜品和规格。</p>
      <el-button type="primary" @click="addCategory">创建第一个分类</el-button>
    </div>
    <div v-else-if="menu" v-loading="loading" class="menu-layout">
      <aside class="category-panel">
        <div class="category-head">
          <span class="panel-caption">分类</span>
          <el-button size="small" :icon="Plus" @click="addCategory">新增</el-button>
        </div>
        <el-scrollbar class="category-scroll">
          <div class="category-list">
            <button
              v-for="category in menu.categories"
              :key="category.id"
              type="button"
              class="category-item"
              :class="{
                active: selectedCategory?.id === category.id,
                disabled: category.status === 0,
              }"
              @click="selectCategory(category.id)"
            >
              <span class="category-main">
                <strong>{{ category.name }}</strong>
                <small>{{ category.dishes.length }} 道菜 · {{ category.status === 1 ? '启用' : '停用' }}</small>
              </span>
              <span class="category-arrow" aria-hidden="true">
                <el-icon :size="14"><ArrowRight /></el-icon>
              </span>
            </button>
          </div>
        </el-scrollbar>
      </aside>

      <section v-if="selectedCategory" class="dish-area">
        <header class="dish-area-head">
          <div>
            <p class="eyebrow">CURRENT CATEGORY</p>
            <h3>
              {{ selectedCategory.name }}
              <span v-if="selectedCategory.status === 0" class="off-tag">已停用</span>
            </h3>
          </div>
          <div class="category-actions">
            <el-button size="small" @click="renameSelectedCategory">重命名</el-button>
            <el-button size="small" @click="toggleSelectedCategory">
              {{ selectedCategory.status === 1 ? '停用分类' : '启用分类' }}
            </el-button>
            <el-button size="small" type="danger" plain @click="removeSelectedCategory">删除分类</el-button>
            <el-button type="primary" :icon="Plus" @click="openCreateDish">新增菜品</el-button>
          </div>
        </header>

        <div v-if="selectedCategory.dishes.length === 0" class="state-panel dish-empty">
          <span class="state-mark" aria-hidden="true"><el-icon :size="22"><Dish /></el-icon></span>
          <strong>这个分类还没有菜品</strong>
          <p>使用右上角的「新增菜品」为这个分类添加第一道菜。</p>
        </div>

        <el-scrollbar v-else class="dish-scroll">
        <div class="dish-grid">
          <article
            v-for="dish in selectedCategory.dishes"
            :key="dish.id"
            class="dish-card"
            :class="{ inactive: dish.status === 0 }"
          >
            <header class="dish-head">
              <div class="dish-title-block">
                <img
                  v-if="dish.cover_url"
                  class="dish-thumb"
                  :src="dish.cover_url"
                  :alt="dish.name"
                />
                <div class="dish-title">
                  <h4>{{ dish.name }}</h4>
                  <div class="dish-badges">
                    <span v-if="dish.is_recommend" class="badge recommend">推荐</span>
                    <span class="badge" :class="dish.status === 1 ? 'on' : 'off'">
                      {{ dish.status === 1 ? '在售' : '已下架' }}
                    </span>
                    <span class="badge neutral">排序 {{ dish.sort }}</span>
                  </div>
                </div>
              </div>
              <strong class="dish-price">{{ formatMoney(dish.price) }}</strong>
            </header>

            <p class="dish-desc">{{ dish.description || '暂无菜品描述' }}</p>

            <div class="sku-list">
              <div v-for="sku in dish.skus" :key="sku.id" class="sku-row">
                <span class="sku-main">
                  <strong>{{ sku.spec_name }}</strong>
                  <small>
                    {{ formatMoney(sku.price) }}
                    · 库存 {{ sku.stock < 0 ? '不限' : sku.stock }}
                    <template v-if="sku.sold_out"> · 已沽清</template>
                    <template v-if="sku.status === 0"> · 已停用</template>
                  </small>
                </span>
                <span class="sku-actions">
                  <el-button link size="small" @click="openEditSku(dish, sku)">编辑</el-button>
                  <el-button link size="small" type="danger" @click="removeSku(sku)">删除</el-button>
                </span>
              </div>
            </div>

            <footer class="dish-foot">
              <el-button size="small" :icon="Plus" @click="openCreateSku(dish)">添加规格</el-button>
              <span class="dish-foot-actions">
                <el-button size="small" @click="openEditDish(dish)">编辑菜品</el-button>
                <el-button size="small" type="danger" plain @click="removeDish(dish)">删除</el-button>
              </span>
            </footer>
          </article>
        </div>
        </el-scrollbar>
      </section>

      <section v-else class="dish-area">
        <div class="state-panel">
          <strong>请选择一个分类</strong>
          <p>从左侧选择分类查看菜品，或者新增一个分类。</p>
        </div>
      </section>
    </div>

    <el-dialog
      v-model="dishDialogVisible"
      :title="editingDish ? '编辑菜品' : '新增菜品'"
      width="min(600px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <el-form label-position="top" class="edit-form">
          <div class="form-row two">
            <el-form-item label="所属分类">
              <el-select v-model="dishForm.category_id" style="width: 100%">
                <el-option
                  v-for="category in menu?.categories ?? []"
                  :key="category.id"
                  :label="category.name"
                  :value="category.id"
                />
              </el-select>
            </el-form-item>
            <el-form-item label="菜品名称">
              <el-input v-model="dishForm.name" maxlength="100" placeholder="例如：招牌牛肉饭" />
            </el-form-item>
          </div>

          <div class="form-row three">
            <el-form-item label="基础价格（元）">
              <el-input-number
                v-model="dishForm.priceYuan"
                :min="0"
                :precision="2"
                :step="1"
                controls-position="right"
              />
            </el-form-item>
            <el-form-item label="排序（数字越小越靠前）">
              <el-input-number
                v-model="dishForm.sort"
                :min="-9999"
                :max="9999"
                controls-position="right"
              />
            </el-form-item>
            <div class="switch-pair">
              <el-form-item label="推荐菜">
                <el-switch v-model="dishForm.is_recommend" />
              </el-form-item>
              <el-form-item label="在售">
                <el-switch v-model="dishForm.status" :active-value="1" :inactive-value="0" />
              </el-form-item>
            </div>
          </div>

          <el-form-item label="菜品描述">
            <el-input
              v-model="dishForm.description"
              type="textarea"
              :rows="2"
              maxlength="500"
              placeholder="口味、食材或推荐理由"
            />
          </el-form-item>
          <el-form-item label="菜品封面（可选）">
            <ImageUploadField
              v-model="dishForm.cover_url"
              purpose="dish"
              placeholder="https://example.com/dish.jpg"
              hint="可本地上传或粘贴图片地址；建议使用正方形或横图。"
            />
          </el-form-item>

          <template v-if="!editingDish">
            <p class="form-note">新菜品至少需要一个初始规格，创建后还可以继续添加规格。</p>
            <div class="form-row three">
              <el-form-item label="初始规格名称">
                <el-input v-model="dishForm.sku_spec_name" maxlength="100" placeholder="默认" />
              </el-form-item>
              <el-form-item label="规格价格（元）">
                <el-input-number
                  v-model="dishForm.sku_priceYuan"
                  :min="0"
                  :precision="2"
                  :step="1"
                  controls-position="right"
                />
              </el-form-item>
              <el-form-item label="库存（-1 不限）">
                <el-input-number
                  v-model="dishForm.sku_stock"
                  :min="-1"
                  :step="1"
                  controls-position="right"
                />
              </el-form-item>
            </div>
          </template>
        </el-form>
      </el-scrollbar>
      <template #footer>
        <el-button @click="dishDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="dishSubmitting" @click="saveDish">
          {{ editingDish ? '保存菜品' : '创建菜品' }}
        </el-button>
      </template>
    </el-dialog>

    <el-dialog
      v-model="skuDialogVisible"
      :title="editingSku ? `编辑规格 · ${skuDish?.name ?? ''}` : `新增规格 · ${skuDish?.name ?? ''}`"
      width="min(520px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <el-form label-position="top" class="edit-form">
          <el-form-item label="规格名称">
            <el-input v-model="skuForm.spec_name" maxlength="100" placeholder="例如：大份 / 加辣" />
          </el-form-item>
          <div class="form-row three">
            <el-form-item label="价格（元）">
              <el-input-number
                v-model="skuForm.priceYuan"
                :min="0"
                :precision="2"
                :step="1"
                controls-position="right"
              />
            </el-form-item>
            <el-form-item label="库存（-1 不限）">
              <el-input-number
                v-model="skuForm.stock"
                :min="-1"
                :step="1"
                controls-position="right"
              />
            </el-form-item>
            <div class="switch-pair">
              <el-form-item label="已沽清">
                <el-switch v-model="skuForm.sold_out" />
              </el-form-item>
              <el-form-item label="启用">
                <el-switch v-model="skuForm.status" :active-value="1" :inactive-value="0" />
              </el-form-item>
            </div>
          </div>
        </el-form>
      </el-scrollbar>
      <template #footer>
        <el-button @click="skuDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="skuSubmitting" @click="saveSku">
          {{ editingSku ? '保存规格' : '创建规格' }}
        </el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.menu-page {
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

.menu-layout {
  display: grid;
  align-items: start;
  gap: var(--space-5);
  grid-template-columns: minmax(230px, 250px) minmax(0, 1fr);
}

.category-panel {
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface);
  box-shadow: var(--shadow-sm);
}

.category-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  padding: var(--space-4) var(--space-4) var(--space-3);
  border-bottom: 1px solid var(--line);
}

.panel-caption {
  color: var(--ink-soft);
  font-family: var(--font-sans);
  font-size: 18px;
  font-weight: 700;
}

.category-scroll {
  max-height: min(68vh, 640px);
}

.category-list {
  display: grid;
  gap: var(--space-1);
  padding: var(--space-2);
}

.category-item {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  width: 100%;
  padding: var(--space-3) var(--space-2);
  border: 0;
  border-radius: 9px;
  color: var(--ink-soft);
  background: transparent;
  text-align: left;
  cursor: pointer;
}

.category-item:hover {
  background: var(--paper);
}

.category-item.active {
  color: var(--accent-dark);
  background: var(--accent-soft);
  box-shadow: inset 3px 0 0 var(--accent);
}

.category-item.disabled .category-main strong {
  color: var(--ink-muted);
  text-decoration: line-through;
}

.category-main {
  min-width: 0;
  flex: 1;
}

.category-main strong,
.category-main small {
  display: block;
}

.category-main strong {
  overflow: hidden;
  font-size: 13px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-main small {
  margin-top: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.category-item.active .category-main small {
  color: var(--accent);
}

.category-arrow {
  display: grid;
  place-items: center;
  color: var(--ink-muted);
}

.dish-area {
  min-width: 0;
}

.dish-scroll {
  max-height: min(72vh, 900px);
}

.dish-area-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
  padding: 0 2px var(--space-3);
  border-bottom: 1px solid var(--line);
}

.dish-area-head h3 {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin: 0;
  font-family: var(--font-sans);
  font-size: 24px;
}

.off-tag {
  padding: 3px var(--space-1);
  border-radius: 4px;
  color: var(--ink-muted);
  background: var(--paper);
  font-family: var(--font-sans);
  font-size: var(--text-xs);
  font-weight: 400;
}

.category-actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
}

.category-actions :deep(.el-button + .el-button) {
  margin-left: 0;
}

.dish-grid {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
}

.dish-card {
  display: flex;
  min-width: 0;
  flex-direction: column;
  padding: var(--space-4) var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 14px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: var(--shadow-sm);
}

.dish-card.inactive {
  background: var(--paper);
}

.dish-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-3);
}

.dish-title-block {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: var(--space-3);
}

.dish-thumb {
  width: 64px;
  height: 64px;
  max-width: 64px;
  flex: 0 0 64px;
  border-radius: 8px;
  object-fit: cover;
}

.dish-title {
  min-width: 0;
}

.dish-title h4 {
  margin: 0;
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 18px;
  line-height: 1.35;
}

.dish-card.inactive .dish-title h4 {
  color: var(--ink-muted);
}

.dish-badges {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
  margin-top: var(--space-2);
}

.badge {
  padding: 3px var(--space-1);
  border-radius: 4px;
  font-size: var(--text-xs);
  line-height: 1.2;
}

.badge.recommend {
  color: var(--accent-dark);
  background: var(--accent-soft);
}

.badge.on {
  color: var(--brand);
  background: var(--brand-soft);
}

.badge.off {
  color: var(--ink-muted);
  background: var(--paper);
}

.badge.neutral {
  color: var(--ink-muted);
  background: var(--paper);
}

.dish-price {
  flex: 0 0 auto;
  color: var(--accent-dark);
  font-family: var(--font-sans);
  font-size: 20px;
}

.dish-desc {
  min-height: 20px;
  margin: var(--space-3) 0 0;
  color: var(--ink-muted);
  font-size: 12px;
  line-height: 1.65;
}

.sku-list {
  display: grid;
  gap: var(--space-2);
  margin-top: var(--space-3);
  padding-top: var(--space-3);
  border-top: 1px dashed var(--line);
}

.sku-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  padding: var(--space-2) var(--space-2);
  border-radius: 8px;
  background: var(--paper);
}

.sku-main {
  min-width: 0;
}

.sku-main strong,
.sku-main small {
  display: block;
}

.sku-main strong {
  color: var(--ink-soft);
  font-size: 12px;
}

.sku-main small {
  margin-top: 3px;
  color: var(--ink-muted);
  font-size: var(--text-xs);
  line-height: 1.5;
}

.sku-actions {
  display: flex;
  flex: 0 0 auto;
  gap: 1px;
}

.sku-actions :deep(.el-button + .el-button) {
  margin-left: 0;
}

.dish-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  margin-top: auto;
  padding-top: var(--space-3);
}

.dish-foot-actions {
  display: flex;
  flex: 0 0 auto;
  gap: var(--space-1);
}

.dish-foot :deep(.el-button + .el-button) {
  margin-left: 0;
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-9) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
}

.state-panel.large {
  padding: var(--space-11) var(--space-5);
}

.dish-empty {
  display: grid;
  width: min(100%, 760px);
  min-height: 250px;
  margin-inline: auto;
  align-content: center;
  padding: var(--space-7) var(--space-6);
  border-style: solid;
  background:
    radial-gradient(ellipse at 50% 0, color-mix(in srgb, var(--accent-soft) 70%, transparent), transparent 62%),
    var(--surface);
  box-shadow: var(--shadow-sm);
}

.dish-empty p {
  max-width: 34em;
}

.state-mark {
  display: grid;
  width: 50px;
  height: 50px;
  place-items: center;
  border-radius: 50%;
  color: var(--accent);
  background: var(--accent-soft);
}

.state-panel strong {
  color: var(--ink-soft);
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
  line-height: 1.8;
}

.edit-form {
  padding-top: 2px;
}

.form-row {
  display: grid;
  gap: var(--space-3);
}

.form-row.two {
  grid-template-columns: 1fr 1.15fr;
}

.form-row.three {
  align-items: start;
  grid-template-columns: 1fr 1fr 1.05fr;
}

.switch-pair {
  display: grid;
  gap: var(--space-2);
  grid-template-columns: 1fr 1fr;
}

.form-note {
  margin: 3px 0 var(--space-3);
  padding: var(--space-2) var(--space-3);
  border-left: 2px solid var(--accent);
  border-radius: 0 6px 6px 0;
  color: var(--accent-dark);
  background: var(--accent-soft);
  font-size: 12px;
  line-height: 1.7;
}

.edit-form :deep(.el-form-item) {
  margin-bottom: var(--space-4);
}

.edit-form :deep(.el-form-item__label) {
  padding-bottom: var(--space-1);
  color: var(--ink-soft);
  font-size: 12px;
  line-height: 1.3;
}

.edit-form :deep(.el-input-number) {
  width: 100%;
}

@media (max-width: 1100px) {
  .menu-layout {
    grid-template-columns: 1fr;
  }

  .category-scroll {
    max-height: none;
  }

  .category-list {
    display: flex;
    width: max-content;
    min-width: 100%;
    padding: 0 var(--space-2) var(--space-2);
  }

  .category-item {
    min-width: 145px;
    width: auto;
  }

  .category-arrow {
    display: none;
  }
}

@media (max-width: 680px) {
  .page-heading,
  .dish-area-head {
    align-items: flex-start;
    flex-direction: column;
  }

  .category-actions {
    justify-content: flex-start;
  }

  .dish-grid {
    grid-template-columns: 1fr;
  }

  .form-row.two,
  .form-row.three {
    grid-template-columns: 1fr;
  }
}
</style>
