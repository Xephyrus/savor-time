import { defineStore } from 'pinia'
import { ref } from 'vue'
import { getHealth } from '@/api/system'
import { ApiError } from '@/api/http'

export type ApiStatus = 'idle' | 'checking' | 'online' | 'offline'

export const useAppStore = defineStore('app', () => {
  const apiStatus = ref<ApiStatus>('idle')
  const apiMessage = ref('尚未检测后端连接')
  const apiVersion = ref('')
  const traceId = ref('')

  async function checkApi() {
    apiStatus.value = 'checking'
    apiMessage.value = '正在连接 SavorTime API…'
    traceId.value = ''

    try {
      const health = await getHealth()
      apiStatus.value = 'online'
      apiVersion.value = health.version
      apiMessage.value = `API 正常 · ${health.service} v${health.version}`
    } catch (error) {
      apiStatus.value = 'offline'
      if (error instanceof ApiError) {
        apiMessage.value = error.message
        traceId.value = error.traceId
      } else {
        apiMessage.value = '连接检查失败，请查看浏览器控制台'
      }
    }
  }

  return {
    apiStatus,
    apiMessage,
    apiVersion,
    traceId,
    checkApi,
  }
})
