export function money(amount) {
    return Number(amount).toLocaleString('sr-Latn-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
export const date = (value) => (value ? value.split('-').reverse().join('.') + '.' : '—')
export function state(record) {
    if (record.is_storno) return 'Storno'
    if (record.late) return 'Kasni'
    return (
        {
            in_preparation: 'Nacrt',
            credited: 'Odobrena u celosti',
            issued: 'Izdata',
            sent: 'Poslata',
            charged: 'Naplaćena',
            paid: 'Naplaćena',
            unpaid: 'Nenaplaćena',
            uncharged: 'Nenaplaćena',
            cancelled: 'Stornirana',
            storned: 'Stornirana',
            storno: 'Stornirana',
        }[record.status] || record.status
    )
}
