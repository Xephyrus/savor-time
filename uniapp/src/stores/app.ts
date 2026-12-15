import { defineStore } from 'pinia'
import { ref } from 'vue'
import { ApiRequestError } from '@/api/request'
import { getHealth } from '@/api/system'

export type ApiStatus = 'idle' | 'checking' | 'online' | 'offline'

export const useAppStore = defineStore('app', () => {
  const apiStatus = ref<ApiStatus>('idle')
  const apiMessage = ref('尚未检测后端连接')
  const apiVersion = ref('')

  async function checkApi() {
    apiStatus.value = 'checking'
    apiMessage.value = '正在连接 SavorTime API…'

    try {
      const health = await getHealth()
      apiStatus.value = 'online'
      apiVersion.value = health.version
      apiMessage.value = `API 正常 · v${health.version}`
      uni.showToast({ title: '后端连接正常', icon: 'success' })
    } catch (error) {
      apiStatus.value = 'offline'
      apiMessage.value =
        error instanceof ApiRequestError
          ? error.message
          : '连接检查失败，请稍后重试'
      uni.showToast({ title: apiMessage.value, icon: 'none' })
    }
  }

  return {
    apiStatus,
    apiMessage,
    apiVersion,
    checkApi,
  }
})
