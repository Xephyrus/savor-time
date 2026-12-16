export interface ParsedDiningCode {
  storeId: number | null
  tableToken: string | null
}

function firstValue(
  params: Record<string, unknown>,
  keys: string[],
): unknown {
  for (const key of keys) {
    if (params[key] !== undefined && params[key] !== null && params[key] !== '') {
      return params[key]
    }
  }

  return undefined
}

function normalizeStoreId(value: unknown): number | null {
  const numeric = Number(value)

  return Number.isInteger(numeric) && numeric > 0 ? numeric : null
}

function normalizeTableToken(value: unknown): string | null {
  if (typeof value !== 'string') {
    return null
  }

  const token = value.trim()

  return token.length === 32 ? token : null
}

export function parseDiningParams(params: Record<string, unknown>): ParsedDiningCode {
  return {
    storeId: normalizeStoreId(firstValue(params, ['store_id', 'storeId'])),
    tableToken: normalizeTableToken(
      firstValue(params, ['table_token', 'tableToken', 'token', 'qr_token']),
    ),
  }
}

function decodeSafely(value: string): string {
  try {
    return decodeURIComponent(value.replace(/\+/g, ' '))
  } catch {
    return value
  }
}

export function parseDiningPayload(raw: string): ParsedDiningCode | null {
  const input = raw.trim()

  if (!input) {
    return null
  }

  if (/^[A-Za-z0-9]{32}$/.test(input)) {
    return { storeId: null, tableToken: input }
  }

  if (input.startsWith('{')) {
    try {
      const parsed = JSON.parse(input) as unknown

      if (parsed && typeof parsed === 'object') {
        const result = parseDiningParams(parsed as Record<string, unknown>)
        return result.storeId !== null || result.tableToken !== null ? result : null
      }
    } catch {
      return null
    }
  }

  let query = input
  const questionIndex = query.lastIndexOf('?')

  if (questionIndex >= 0) {
    query = query.slice(questionIndex + 1)
  }

  const hashIndex = query.indexOf('#')
  if (hashIndex >= 0) {
    query = query.slice(0, hashIndex)
  }

  if (!query.includes('=')) {
    return null
  }

  const params: Record<string, string> = {}

  for (const segment of query.split('&')) {
    const [rawKey, ...rest] = segment.split('=')
    if (!rawKey) {
      continue
    }

    params[decodeSafely(rawKey)] = decodeSafely(rest.join('='))
  }

  const result = parseDiningParams(params)

  return result.storeId !== null || result.tableToken !== null ? result : null
}
