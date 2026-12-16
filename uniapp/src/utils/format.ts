export function formatPrice(cents: number): string {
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

  const pad = (n: number) => String(n).padStart(2, '0')

  return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}

export function generateClientToken(): string {
  const randomPart = Math.random().toString(36).slice(2, 10)

  return `co-${Date.now().toString(36)}-${randomPart}`
}
