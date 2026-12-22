import en from '../../lang/en.json'
import ru from '../../lang/ru.json'

const messages = {
    en,
    ru,
    sr: { 'jedna faktura': 'faktura', 'dve fakture': 'fakture', 'pet faktura': 'faktura' },
}
let language = 'sr'
export let formatLocale = 'sr-Latn-RS'
export function setLocale(value) {
    language = Object.hasOwn(messages, value) ? value : 'sr'
    formatLocale = language === 'sr' ? 'sr-Latn-RS' : language === 'en' ? 'en-GB' : 'ru-RU'
    document.documentElement.lang = formatLocale
}
export function tr(source) {
    return Object.hasOwn(messages[language], source) ? messages[language][source] : source
}

export function plural(n, one, few, many) {
    const category = new Intl.PluralRules(formatLocale).select(n)
    return category === 'one' ? one : category === 'few' ? few : many
}
