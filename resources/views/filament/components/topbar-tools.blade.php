<div x-data="{ started: false }">
    <button type="button" aria-haspopup="dialog" aria-label="{{ __('Pomoć') }}"
        x-on:click="started = true; $refs.chat.showModal()"
        style="display:flex;align-items:center;gap:6px;padding:8px 12px;border-radius:24px;background:linear-gradient(115deg,#4338ca,#6d28d9);color:white;font-size:14px;font-weight:600;box-shadow:0 3px 12px #6366f144;cursor:pointer">
        <x-heroicon-o-chat-bubble-left-ellipsis style="width:20px;height:20px" />
        <span>{{ __('Pomoć') }}</span>
    </button>
    <dialog x-ref="chat" aria-label="{{ __('Paušalci pomoć') }}" x-on:click.self="$refs.chat.close()"
        style="position:fixed;inset:72px 12px auto auto;margin:0;padding:0;border:0;border-radius:16px;width:min(400px,100vw - 24px);height:min(640px,100dvh - 172px);box-shadow:0 12px 44px #0004">
        <div style="display:flex;flex-direction:column;height:100%">
            <header style="display:flex;align-items:center;justify-content:space-between;padding:10px 16px;background:#4338ca;color:white;font-weight:600">
                {{ __('Paušalci · AI pomoć') }}
                <button type="button" autofocus aria-label="{{ __('Zatvori pomoć') }}" x-on:click="$refs.chat.close()" style="padding:6px;cursor:pointer">
                    <x-heroicon-o-x-mark style="width:20px;height:20px" />
                </button>
            </header>
            <template x-if="started">
                <iframe title="{{ __('Razgovor sa asistentom') }}" style="width:100%;flex:1;min-height:0;border:0"
                    src="https://www.chatbase.co/chatbot-iframe/WXi41rusdLk7aMCPkR2oc"></iframe>
            </template>
        </div>
    </dialog>
</div>
@include('filament.components.language-switcher')
