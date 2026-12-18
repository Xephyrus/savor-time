<script setup lang="ts">
import { computed, ref } from 'vue'
import { Delete, Plus, Upload } from '@element-plus/icons-vue'
import { ElButton, ElIcon, ElInput, ElMessage, ElUpload } from 'element-plus'
import type { UploadRequestOptions } from 'element-plus'
import { uploadStoreImage, type StoreUploadPurpose } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const model = defineModel<string>({ default: '' })

const props = withDefaults(
  defineProps<{
    purpose?: StoreUploadPurpose
    placeholder?: string
    hint?: string
  }>(),
  {
    purpose: 'general',
    placeholder: 'https://example.com/image.jpg',
    hint: '支持 jpg / png / webp，最大 2MB；也可直接粘贴图片地址。',
  },
)

const auth = useAuthStore()
const uploading = ref(false)

const previewUrl = computed(() => model.value.trim())

async function handleUpload(options: UploadRequestOptions) {
  const storeId = auth.currentStoreId
  if (!storeId) {
    ElMessage.warning('请先选择门店')
    return
  }

  const raw = options.file
  if (!(raw instanceof File)) {
    ElMessage.error('无法读取上传文件')
    return
  }

  uploading.value = true
  try {
    const result = await uploadStoreImage(storeId, raw, props.purpose)
    model.value = result.url
    ElMessage.success('图片已上传')
    options.onSuccess?.(result)
  } catch (error) {
    const message = error instanceof ApiError ? error.message : '图片上传失败'
    ElMessage.error(message)
  } finally {
    uploading.value = false
  }
}

function clearImage() {
  model.value = ''
}
</script>

<template>
  <div class="image-upload-field">
    <div class="preview-row">
      <div class="preview-box" :class="{ empty: !previewUrl }">
        <img v-if="previewUrl" :src="previewUrl" alt="预览" />
        <span v-else class="preview-empty">暂无图片</span>
      </div>
      <div class="preview-actions">
        <el-upload
          :show-file-list="false"
          :http-request="handleUpload"
          accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
          :disabled="uploading || !auth.currentStoreId"
        >
          <el-button type="primary" plain :loading="uploading" :icon="Upload">
            {{ uploading ? '上传中…' : '本地上传' }}
          </el-button>
        </el-upload>
        <el-button
          v-if="previewUrl"
          :icon="Delete"
          :disabled="uploading"
          @click="clearImage"
        >
          清除
        </el-button>
      </div>
    </div>

    <el-input v-model="model" clearable :placeholder="placeholder">
      <template #prefix>
        <el-icon><Plus /></el-icon>
      </template>
    </el-input>
    <p class="field-hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.image-upload-field {
  display: grid;
  gap: var(--space-2);
  width: 100%;
}

.preview-row {
  display: flex;
  align-items: flex-end;
  gap: var(--space-3);
}

.preview-box {
  display: grid;
  place-items: center;
  width: 112px;
  height: 112px;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--accent-soft);
}

.preview-box.empty {
  color: var(--ink-muted);
  font-size: 12px;
}

.preview-box img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.preview-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.field-hint {
  margin: 0;
  color: var(--ink-soft);
  font-size: 12px;
  line-height: 1.6;
}
</style>
