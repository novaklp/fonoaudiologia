@if($showSpecialForm)
<div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showSpecialForm',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="commission-special-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading"><h2 id="commission-special-title">Registrar anticipo o ajuste manual</h2><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showSpecialForm',false)" aria-label="Cerrar anticipo o ajuste"><x-icon name="x"/></button></div>
        <form wire:submit="reviewSpecial">
            <div class="form-grid">
                @foreach($errors->getMessages() as $field=>$messages)@if(str_starts_with($field,'special.'))@foreach($messages as $message)<p class="error wide" role="alert">{{ $message }}</p>@endforeach @endif @endforeach
                <x-form-field label="Clínica" model="special.clinic_id" type="select" :live="true"><option value="">Seleccioná una clínica</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Tipo de movimiento" model="special.type" type="select" :live="true"><option value="anticipada">Anticipo manual</option><option value="ajuste_saldo">Ajuste de saldo manual</option></x-form-field>
                <x-form-field label="Factura vigente vinculada" model="special.invoice_id" type="select" :wide="true" :live="true"><option value="">Seleccioná una factura vigente de la clínica</option>@foreach($specialInvoices as $item)<option value="{{ $item->fac_id }}">{{ $item->identificacion }} · {{ $item->fac_periodo }} · {{ $item->fac_contexto['paciente'] ?? 'Institucional' }} ($ {{ App\Services\ExactDecimal::display($item->fac_importe_bruto) }})</option>@endforeach</x-form-field>
                <x-form-field label="Fecha del movimiento" model="special.date" type="date"/>
                <x-form-field label="Importe del movimiento ($)" model="special.amount" inputmode="decimal" hint="En anticipo debe ser positivo; en ajuste admite 0,00 si es absorción de saldo previo."/>
                <x-form-field label="IOMA incluido ($ · opcional)" model="special.ioma" inputmode="decimal"/>
                <x-form-field label="Particulares incluidos ($ · opcional)" model="special.private" inputmode="decimal"/>
                <x-form-field label="Referencia de hoja o pago (opcional)" model="special.reference" :wide="true"/>
                <x-form-field label="Motivo obligatorio (mínimo 5 caracteres)" model="special.reason" type="textarea" :wide="true"/>
                <x-form-field label="Observaciones adicionales (opcional)" model="special.notes" type="textarea" :wide="true"/>
                @if($specialReview)
                    <section class="notice wide" aria-label="Revisión de anticipo o ajuste"><h3>Revisión · {{ $specialReview['clinic'] }}</h3>
                        <p><strong>{{ $specialReview['row']['invoice'] }}</strong> · {{ $specialReview['row']['patient'] }} · {{ $specialReview['row']['period'] }}<br>Tipo: {{ $specialReview['type']==='anticipada'?'Anticipo manual':'Ajuste de saldo manual' }} · Motivo: {{ $specialReview['row']['reason'] }}</p>
                        <p>Importe movimiento: $ {{ App\Services\ExactDecimal::display($specialReview['row']['amount']) }} · IOMA: $ {{ App\Services\ExactDecimal::display($specialReview['ioma']) }} · Particulares: $ {{ App\Services\ExactDecimal::display($specialReview['private']) }}<br><strong>Total entregado en hoja: $ {{ App\Services\ExactDecimal::display($specialReview['total']) }}</strong></p>
                        <label class="check"><input class="form-check-input" type="checkbox" wire:model="specialConfirmed">Confirmo el registro manual de este {{ $specialReview['type']==='anticipada'?'anticipo':'ajuste de saldo' }} sin compensación automática.</label>
                    </section>
                @endif
                <p class="muted wide">Este registro documenta manualmente un anticipo o ajuste de saldo con motivo explícito; nunca realiza compensaciones ni pagos automáticos sobre comisiones normales pendientes.</p>
            </div>
            <div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showSpecialForm',false)">Cancelar</button><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="reviewSpecial,saveSpecial">Revisar movimiento</button>@if($specialReview)<button type="button" class="btn btn-primary" wire:click="saveSpecial" wire:loading.attr="disabled" wire:target="saveSpecial,reviewSpecial">Registrar movimiento</button>@endif</div>
        </form>
    </section>
</div>
@endif