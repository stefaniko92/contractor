@if($totals->isNotEmpty())
    <div class="finance p-5">
        <div class="fin-summary">
            @foreach(['Fakturisano', 'Naplaćeno', 'Za naplatu'] as $index => $label)
                <div>
                    <small>{{ $label }} · filtrirani prikaz</small>
                    @foreach($totals as $total)
                        <strong>{{ number_format(match ($index) {
                            0 => $total->billed,
                            1 => $total->collected,
                            2 => $total->billed - $total->collected,
                        }, 2, ',', '.') }} {{ $total->currency }}</strong>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
@endif
