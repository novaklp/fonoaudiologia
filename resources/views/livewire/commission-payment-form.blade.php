@if($showForm)
<div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showForm',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="commission-payment-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading"><h2 id="commission-payment-title">Registrar rendición de comisiones</h2><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar nueva rendición"><x-icon name="x"/></button></div>
        <form wire:submit="reviewPayment">
            <div class="form-grid">
                @foreach($errors->getMessages() as $field=>$messages)@if(str_starts_with($field,'draft.'))@foreach($messages as $message)<p class="error wide" role="alert">{{ $message }}</p>@endforeach @endif @endforeach
                <x-form-field label="Clínica de la rendición" model="draft.clinic_id" type="select" :live="true"><option value="">Seleccioná una clínica</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Fecha del pago realizado" model="draft.date" type="date"/>
                <x-form-field label="IOMA incluido ($ · opcional)" model="draft.ioma" inputmode="decimal" hint="Se suma al total entregado de la hoja."/>
                <x-form-field label="Particulares incluidos ($ · opcional)" model="draft.private" inputmode="decimal" hint="Se suma al total entregado de la hoja."/>
                <x-form-field label="Referencia de hoja o pago (opcional)" model="draft.reference" :wide="true"/>
                <x-form-field label="Observaciones de la rendición (opcional)" model="draft.notes" type="textarea" :wide="true"/>
                <div class="notice wide"><p>Seleccioná facturas cobradas de esta clínica y registrá su base neta identificada, sin repartir retenciones del lote. Cada comisión se paga completa; podés rendir solo parte del conjunto de facturas.</p><p>El importe final se ingresa según lo acordado, también con porcentaje histórico de 0 %. La referencia porcentual se muestra exacta, sin redondeo. Cambiar de clínica vacía la selección.</p></div>
                <section class="wide" aria-label="Facturas con comisión pendiente"><h3>Facturas disponibles</h3>
                    @if($pending)
                        <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Selección de facturas para rendir"><table class="table table-vcenter"><thead><tr><th>Factura / período</th><th>Paciente</th><th>Bruto / % histórico</th><th>OP / neto del lote</th><th>Seleccionar</th></tr></thead><tbody>
                        @forelse($pending as $item)<tr wire:key="pending-commission-{{ $item['id'] }}"><td data-label="Factura / período">{{ $item['invoice'] }}<small class="d-block muted">{{ $item['period'] }}</small></td><td data-label="Paciente">{{ $item['patient'] }}</td><td data-label="Bruto / % histórico">$ {{ App\Services\ExactDecimal::display($item['gross']) }}<small class="d-block muted">{{ $item['percentage'] ?? 'Por revisar' }}@if($item['percentage']!==null) % @endif</small></td><td data-label="OP / neto del lote">{{ $item['op'] ?: 'Por revisar' }}@if($item['bank_net']!==null)<small class="d-block muted">$ {{ App\Services\ExactDecimal::display($item['bank_net']) }} · total de la acreditación</small>@endif</td><td data-label="Seleccionar">@if($item['issue'])<span class="error">{{ $item['issue'] }}</span>@elseif(in_array($item['id'],$invoiceIds,true))<span class="badge">Seleccionada</span>@else<button type="button" class="btn btn-outline-secondary" wire:click="addInvoice({{ $item['id'] }})" aria-label="Seleccionar {{ $item['invoice'] }}">Seleccionar</button>@endif</td></tr>
                        @empty<tr><td colspan="5"><p class="muted">No hay facturas cobradas con comisión normal pendiente para esta clínica.</p></td></tr>@endforelse
                        </tbody></table></div><div class="app-pagination">{{ $pending->links() }}</div>
                    @else<p class="muted">Seleccioná la clínica para consultar sus facturas cobradas.</p>@endif
                </section>
                <section class="wide" aria-label="Comisiones seleccionadas"><div class="row-actions"><h3>{{ count($invoiceIds) }} {{ count($invoiceIds)===1?'comisión seleccionada':'comisiones seleccionadas' }}</h3>@if(count($invoiceIds))<button type="button" class="btn btn-outline-secondary" wire:click="$refresh" wire:loading.attr="disabled">Actualizar referencias</button>@endif</div>
                    @forelse($draftRows as $item)
                        <article class="card panel mb-3" wire:key="draft-commission-{{ $item['id'] }}">
                            <div class="row-actions"><strong>{{ $item['invoice'] }} · {{ $item['patient'] }} · {{ $item['period'] }}</strong><button type="button" class="btn btn-link text-button" wire:click="removeInvoice({{ $item['id'] }})" aria-label="Quitar {{ $item['invoice'] }}">Quitar</button></div>
                            @if($item['issue'])<p class="error" role="alert">{{ $item['issue'] }}</p>@endif
                            <div class="form-grid">
                                <label for="commission-base-{{ $item['id'] }}"><span>Base neta identificada ($)</span><input class="form-control" id="commission-base-{{ $item['id'] }}" type="text" inputmode="decimal" wire:model="entries.{{ $item['id'] }}.net_base" aria-label="Base neta de {{ $item['invoice'] }}"></label>
                                <label for="commission-amount-{{ $item['id'] }}"><span>Comisión final acordada ($)</span><input class="form-control" id="commission-amount-{{ $item['id'] }}" type="text" inputmode="decimal" wire:model="entries.{{ $item['id'] }}.amount" aria-label="Comisión final de {{ $item['invoice'] }}"></label>
                                @php($draftBase=App\Services\ExactDecimal::canonical(is_string($entries[$item['id']]['net_base']??null)?$entries[$item['id']]['net_base']:''))
                                <p class="muted wide">Porcentaje histórico: {{ $item['percentage'] ?? 'Por revisar' }} %. Referencia exacta sin redondeo: @if($draftBase!==null && $item['percentage']!==null)$ {{ str_replace('.',',',App\Services\CommissionService::reference($draftBase,$item['percentage'])) }}@else ingresá una base válida.@endif Se recalcula al actualizar referencias o revisar la rendición.</p>
                            </div>
                        </article>
                    @empty<p class="muted">Agregá las facturas que vas a incluir en este pago. Las demás conservarán su comisión pendiente.</p>@endforelse
                </section>
                @if($review)
                    <section class="notice wide" aria-label="Revisión de rendición"><h3>Revisión · {{ $review['clinic'] }}</h3>
                        @foreach($review['rows'] as $item)<p><strong>{{ $item['invoice'] }}</strong> · {{ $item['patient'] }} · {{ $item['period'] }}<br>Base $ {{ App\Services\ExactDecimal::display($item['net_base']) }} · {{ $item['percentage'] }} % · referencia exacta $ {{ str_replace('.',',',$item['reference']) }}<br>Comisión completa a registrar: <strong>$ {{ App\Services\ExactDecimal::display($item['amount']) }}</strong></p>@endforeach
                        <p>Subtotal comisiones OS: $ {{ App\Services\ExactDecimal::display($review['items_total']) }} · IOMA: $ {{ App\Services\ExactDecimal::display($review['ioma']) }} · Particulares: $ {{ App\Services\ExactDecimal::display($review['private']) }}<br><strong>Total entregado: $ {{ App\Services\ExactDecimal::display($review['total']) }}</strong></p>
                        <label class="check"><input class="form-check-input" type="checkbox" wire:model="confirmed">Confirmo el pago realizado de estos ítems completos y sus importes finales.</label>
                    </section>
                @endif
                <p class="muted wide">Ingresá importes reales con hasta dos decimales y sin separadores de miles. Se registra un pago externo; guardar no transfiere dinero. Para anticipos o ajustes manuales de saldo usá el botón «Anticipo / ajuste».</p>
            </div>
            <div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showForm',false)">Cancelar</button><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="reviewPayment,save">Revisar rendición</button>@if($review)<button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save,reviewPayment">Registrar pago completo</button>@endif</div>
        </form>
    </section>
</div>
@endif
