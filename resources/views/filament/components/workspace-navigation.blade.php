@auth
    <div id="panel-navigation" wire:ignore data-workspace="{{ json_encode(app(\App\Services\InvoiceWorkspace::class)->navigation(auth()->user())) }}"></div>
    @vite('resources/js/panel-navigation.js')
@endauth
