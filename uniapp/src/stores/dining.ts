import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { MenuData } from '@/types/customer'
import {
  parseDiningParams,
  parseDiningPayload,
  type ParsedDiningCode,
} from '@/utils/dining'

const STORAGE_KEY = 'savor_dining_context'

interface DiningContextState {
  storeId: number | null
  tableId: number | null
  tableToken: string
  tableNo: string
  storeName: string
  address: string
  bannerUrl: string
  businessHours: string
}

function emptyContext(): DiningContextState {
  return {
    storeId: null,
    tableId: null,
    tableToken: '',
    tableNo: '',
    storeName: '',
    address: '',
    bannerUrl: '',
    businessHours: '',
  }
}

function readStoredContext(): DiningContextState {
  const raw = uni.getStorageSync(STORAGE_KEY) as unknown

  if (!raw) {
    return emptyContext()
  }

  try {
    const value = typeof raw === 'string'
      ? JSON.parse(raw) as Partial<DiningContextState>
      : raw as Partial<DiningContextState>

    return {
      ...emptyContext(),
      ...value,
      tableToken: typeof value.tableToken === 'string' ? value.tableToken : '',
    }
  } catch {
    return emptyContext()
  }
}

export const useDiningStore = defineStore('dining', () => {
  const context = ref<DiningContextState>(readStoredContext())
  const hasTable = computed(() => context.value.tableId !== null)
  const hasContext = computed(
    () => context.value.storeId !== null || context.value.tableToken !== '',
  )

  function persist() {
    uni.setStorageSync(STORAGE_KEY, JSON.stringify(context.value))
  }

  function applyParsed(parsed: ParsedDiningCode, clearTable: boolean) {
    if (parsed.storeId !== null && parsed.storeId !== context.value.storeId) {
      context.value.tableId = null
      context.value.tableToken = ''
      context.value.tableNo = ''
    }

    if (parsed.storeId !== null) {
      context.value.storeId = parsed.storeId
    }

    if (parsed.tableToken !== null) {
      if (parsed.storeId === null) {
        context.value.storeId = null
      }
      context.value.tableToken = parsed.tableToken
      context.value.tableId = null
      context.value.tableNo = ''
    } else if (clearTable) {
      context.value.tableToken = ''
      context.value.tableId = null
      context.value.tableNo = ''
    }

    context.value.storeName = ''
    context.value.address = ''
    context.value.bannerUrl = ''
    context.value.businessHours = ''
    persist()
  }

  function setFromParams(params: Record<string, unknown>, clearTable = false) {
    const parsed = parseDiningParams(params)

    if (parsed.storeId === null && parsed.tableToken === null) {
      return false
    }

    applyParsed(parsed, clearTable)
    return true
  }

  function setFromCode(raw: string) {
    const input = raw.trim()

    if (!input) {
      return false
    }

    const fromText = parseDiningPayload(input)

    if (!fromText) {
      return false
    }

    applyParsed(fromText, true)
    return true
  }

  function applyMenu(menu: MenuData) {
    context.value.storeId = menu.store.id
    context.value.storeName = menu.store.name
    context.value.address = menu.store.address ?? ''
    context.value.bannerUrl = menu.store.banner_url ?? ''
    context.value.businessHours = menu.store.business_hours ?? ''

    if (menu.table) {
      context.value.tableId = menu.table.id
      context.value.tableNo = menu.table.table_no
    } else {
      context.value.tableId = null
      context.value.tableNo = ''
      context.value.tableToken = ''
    }

    persist()
  }

  function clearTable() {
    context.value.tableId = null
    context.value.tableNo = ''
    context.value.tableToken = ''
    persist()
  }

  function clearAll() {
    context.value = emptyContext()
    uni.removeStorageSync(STORAGE_KEY)
  }

  return {
    context,
    hasTable,
    hasContext,
    setFromParams,
    setFromCode,
    applyMenu,
    clearTable,
    clearAll,
  }
})
