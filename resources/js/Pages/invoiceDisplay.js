import { tr, formatLocale } from '../locale'
export function money(amount) {
    return Number(amount).toLocaleString(formatLocale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
export const date = (value) => (value ? value.split('-').reverse().join('.') + '.' : '—')
export function state(record) {
    if (record.is_storno) return tr('Storno')
    if (record.late) return tr('Kasni')
    return (
        {
            in_preparation: tr('Nacrt'),
            credited: tr('Odobrena u celosti'),
            issued: tr('Izdata'),
            sent: tr('Poslata'),
            charged: tr('Naplaćena'),
            paid: tr('Naplaćena'),
            unpaid: tr('Nenaplaćena'),
            uncharged: tr('Nenaplaćena'),
            cancelled: tr('Stornirana'),
            storned: tr('Stornirana'),
            storno: tr('Stornirana'),
        }[record.status] || record.status
    )
}
