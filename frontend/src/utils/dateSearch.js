import { format, isValid, parse, parseISO } from 'date-fns'

export function parseDateSearch(query, month) {
  const value = query.trim()
  if (!value) return null

  if (/^\d{1,2}$/.test(value)) {
    const day = Number(value)
    if (day < 1 || day > 31) return null
    const date = new Date(month.getFullYear(), month.getMonth(), day)
    return date.getMonth() === month.getMonth() ? date : null
  }

  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    const date = parseISO(value)
    return isValid(date) && format(date, 'yyyy-MM-dd') === value ? date : null
  }

  const reference = new Date(month.getFullYear(), month.getMonth(), 1)
  for (const pattern of ['MMM d', 'MMMM d']) {
    const date = parse(value, pattern, reference)
    if (isValid(date)) return date
  }
  return null
}
