<script setup>
import { tr } from '../locale'

import UiIcon from './UiIcon.vue'
const props = defineProps({
    form: Object,
    fields: Object,
    company: Boolean,
    options: Object,
    loading: Boolean,
})
defineEmits(['lookup', 'save', 'close', 'reset'])
const groups = props.company
    ? [
          [
              tr('Registracija'),
              'folder',
              [
                  'company_tax_id',
                  'company_registry_number',
                  'company_status',
                  'company_name',
                  'company_full_name',
                  'company_activity_code',
                  'company_activity_desc',
                  'company_registration_date',
              ],
          ],
          [
              tr('Sedište i kontakt'),
              'users',
              [
                  'company_address',
                  'company_address_number',
                  'company_postal_code',
                  'company_city',
                  'company_municipality',
                  'company_phone',
                  'company_email',
              ],
          ],
          [
              tr('Izgled fakture'),
              'bill',
              ['logo', 'issue_place', 'pdf_language', 'pdf_style', 'pdf_logo_size', 'pdf_color', 'pdf_hide_brand', 'show_email_on_invoice', 'invoice_note_domestic', 'invoice_note_foreign'],
          ],
      ]
    : [
          [
              tr('Osnovni podaci'),
              'users',
              [
                  'tax_id',
                  'registration_number',
                  'client_type',
                  'company_name',
                  'is_domestic',
                  'vat_number',
                  'jbkjs',
              ],
          ],
          [tr('Adresa i kontakt'), 'folder', ['address', 'city', 'country', 'email', 'phone']],
          [tr('Fakturisanje'), 'bill', ['currency', 'default_place_of_sale', 'payment_days', 'notes']],
      ]

function type(key) {
    if (key === 'pdf_color') return 'color'
    if (key === 'payment_days') return 'number'
    if (key.includes('email')) return 'email'
    if (key.includes('phone')) return 'tel'
    if (key.includes('date')) return 'date'
    return 'text'
}
</script>
<template>
    <form class="business-form" @submit.prevent="$emit('save')">
        <section v-for="[title, icon, keys] in groups" :key="title">
            <h2><UiIcon :name="icon" />{{ title }}</h2>
            <div class="business-fields">
                <template v-for="key in keys" :key="key">
                    <div v-if="fields[key]" :class="['business-field', key]">
                        <template v-if="['is_domestic', 'pdf_hide_brand', 'show_email_on_invoice'].includes(key)"
                            ><label class="check"
                                ><input type="checkbox" v-model="form[key]" />{{ fields[key] }}</label
                            ></template
                        >
                        <template v-else>
                            <label :for="'business-' + key">{{ fields[key] }}</label>
                            <div v-if="key === 'logo'" class="logo-upload">
                                <label class="action" for="business-logo"
                                    ><UiIcon name="plus" :size="15" />{{ tr('Izaberi logo') }}</label
                                >
                                <input
                                    class="file-native"
                                    type="file"
                                    id="business-logo"
                                    :key="form.logo?.name"
                                    accept=".jpg,.jpeg,.png,.webp"
                                    @change="form.logo = $event.target.files[0] ?? null"
                                />
                                <small>{{ form.logo?.name || tr('PNG, JPG ili WebP · do 2 MB') }}</small>
                            </div>
                            <select v-else-if="options[key]" :id="'business-' + key" v-model="form[key]">
                                <option v-if="key === 'pdf_language'" :value="null">{{ tr('Prema klijentu') }}</option>
                                <option v-for="(label, value) in options[key]" :key="value" :value="value">
                                    {{ label }}
                                </option>
                            </select>
                            <textarea
                                v-else-if="key.includes('note')"
                                :id="'business-' + key"
                                rows="3"
                                v-model="form[key]"
                                :placeholder="
                                    key === 'notes' ? tr('Beleška o klijentu') : tr('Tekst na fakturi')
                                "
                            />
                            <div v-else-if="['tax_id', 'company_tax_id'].includes(key)" class="lookup-pair">
                                <input
                                    :id="'business-' + key"
                                    v-model="form[key]"
                                    :disabled="loading"
                                    @keydown.enter.prevent="$emit('lookup')"
                                    :placeholder="tr('Unesi PIB')"
                                />
                                <button
                                    type="button"
                                    :disabled="loading || !form[key]"
                                    @click="$emit('lookup')"
                                >
                                    <UiIcon name="search" :size="15" />{{
                                        loading ? tr('Pretraga…') : tr('Popuni po PIB-u')
                                    }}
                                </button>
                            </div>
                            <input
                                v-else
                                :id="'business-' + key"
                                :type="type(key)"
                                :required="key === 'company_name'"
                                v-model="form[key]"
                            />
                        </template>
                        <small v-if="form.errors[key]" class="late">{{ form.errors[key] }}</small>
                    </div>
                </template>
            </div>
        </section>
        <div class="row business-actions">
            <small role="status">{{
                form.processing
                    ? tr('Čuvanje…')
                    : form.isDirty
                      ? tr('Nesačuvane izmene')
                      : form.id
                        ? tr('Sačuvani podaci')
                        : tr('Novi unos')
            }}</small>
            <div class="actions">
                <button
                    type="button"
                    v-if="!company"
                    :disabled="loading || form.processing"
                    @click="$emit('close')"
                >
                    {{ tr('Odustani') }}
                </button>
                <button
                    type="button"
                    v-if="company && form.isDirty"
                    :disabled="loading || form.processing"
                    @click="$emit('reset')"
                >
                    {{ tr('Poništi izmene') }}
                </button>
                <button class="primary" :disabled="form.processing || loading">
                    <UiIcon name="check" :size="16" />{{ tr('Sačuvaj')
                    }}{{ company ? ' ' + tr('izmene') : ' ' + tr('klijenta') }}
                </button>
            </div>
        </div>
    </form>
</template>
