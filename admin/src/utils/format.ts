export function formatMoney(cents: number): string {
  return `¥${(cents / 100).toFixed(2)}`
}

export function formatDateTime(value: string | null): string {
  if (!value) {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return date.toLocaleString('zh-CN', {
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  })
}

export function formatYuanToCents(value: number): number {
  return Math.round(value * 100)
}

export function formatCentsToYuan(cents: number): number {
  return cents / 100
}
