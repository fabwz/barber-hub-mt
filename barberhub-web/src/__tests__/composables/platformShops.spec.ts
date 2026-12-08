import { describe, expect, it } from 'vitest'

import { formatDayMonthYear } from '@/composables/format'
import { readInstallments } from '@/composables/platformShops'

describe('readInstallments', () => {
  it('reads the installments of the contract in the order the API sends them', () => {
    expect(
      readInstallments([
        { vence: '2026-11-10', monto: 25000, estado: 'pendiente' },
        { vence: '2026-10-10', monto: 25000, estado: 'pagada' },
      ]),
    ).toEqual([
      { dueOn: '2026-11-10', amount: 25000, status: 'pendiente' },
      { dueOn: '2026-10-10', amount: 25000, status: 'pagada' },
    ])
  })

  it('drops whatever does not have the shape, and reads nothing from an empty list', () => {
    expect(readInstallments([])).toEqual([])
    expect(
      readInstallments([
        null,
        'cuota',
        42,
        {},
        { vence: '10/11/2026', monto: 25000, estado: 'pendiente' },
        { vence: '2026-11-10', monto: Number.NaN, estado: 'pendiente' },
        { vence: '2026-11-10', monto: 25000, estado: 'vencida' },
      ]),
    ).toEqual([])
  })
})

describe('formatDayMonthYear', () => {
  it('writes the day, the month and the year with no weekday', () => {
    expect(formatDayMonthYear('2026-07-10')).toBe('10 jul 2026')
    expect(formatDayMonthYear('2026-01-05')).toBe('5 ene 2026')
  })
})
