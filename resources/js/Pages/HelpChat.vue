<script setup>
import { tr } from '../locale'

import { ref } from 'vue'
import UiIcon from './UiIcon.vue'
const props = defineProps({ agent: String })
const url = 'https://www.chatbase.co/chatbot-iframe/' + encodeURIComponent(props.agent)
const chat = ref(null)
const started = ref(false)
function open() {
    started.value = true
    chat.value.showModal()
}
</script>
<template>
    <button class="chat-launch" :aria-label="tr('Pomoć')" aria-haspopup="dialog" @click="open">
        <UiIcon name="chat" /><span>{{ tr('Pomoć') }}</span>
    </button>
    <dialog class="help-chat" ref="chat" :aria-label="tr('Paušalci pomoć')" @click.self="chat.close()">
        <div class="help-content">
            <div class="row">
                <strong>{{ tr('Paušalci · AI pomoć') }}</strong
                ><button :aria-label="tr('Zatvori pomoć')" autofocus @click="chat.close()">
                    <UiIcon name="close" />
                </button>
            </div>
            <small>{{ tr('Ne šalji lozinke, API ključeve ili lične podatke.') }}</small>
            <iframe
                v-if="started"
                :title="tr('Razgovor sa Paušalci asistentom')"
                :src="url"
                referrerpolicy="origin"
            ></iframe>
            <a :href="url" target="_blank" rel="noopener noreferrer">{{
                tr('Otvori razgovor u novoj kartici ↗')
            }}</a>
        </div>
    </dialog>
</template>
<style scoped>
.ws-tools .chat-launch {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 7px;
    color: #4c5067;
}
.help-chat {
    margin: auto 16px 16px auto;
    border: none;
    box-shadow: 0 14px 50px #20213a26;
    border-radius: 18px;
    padding: 0;
    width: min(420px, calc(100vw - 32px));
    max-width: none;
    max-height: none;
    color: var(--ink);
}
.help-chat::backdrop {
    background: #20213a38;
}
.help-content {
    display: flex;
    flex-direction: column;
    height: min(710px, calc(100dvh - 32px));
    padding: 10px 16px;
    gap: 9px;
}
.help-content iframe {
    border: none;
    flex: 1;
    width: 100%;
    min-height: 0;
}
.help-content a {
    font-size: 12px;
    color: var(--accent);
    padding: 5px;
    text-align: center;
}
@media (max-width: 650px) {
    .chat-launch span {
        display: none;
    }
}
</style>
