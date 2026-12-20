<div wire:ignore class="fin-sheet" x-show="draftHtml"
    x-data="{
        width: 0, height: 1123, observer: null,
        init() {
            this.observer = new ResizeObserver(([entry]) => {
                this.width = entry.contentRect.width
                if (this.width) this.measure()
            })
            this.observer.observe(this.$el)
        },
        measure() {
            const body = this.$root.querySelector('iframe').contentDocument?.body
            this.height = Math.max(1123, body?.scrollHeight || 0)
        },
        destroy() { this.observer?.disconnect() }
    }"
    :style="{ height: (height * width / 794) + 'px' }">
    <iframe title="Pregled fakture" sandbox="allow-same-origin" :srcdoc="draftHtml"
        @load="measure()"
        :style="{ height: height + 'px', transform: 'scale(' + width / 794 + ')' }"></iframe>
</div>
