@if($showForm)
<div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showForm',false)">
    <section class="modal-content app-dialog document-viewer" role="dialog" aria-modal="true" aria-labelledby="commission-payment-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading"><div><span class="section-kicker">RENDICIÓN DE PERÍODOS COBRADOS</span><h2 id="commission-payment-title">Registrar rendición de comisiones</h2></div><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar nueva rendición"><x-icon name="x"/></button></div>
        <form wire:submit="reviewPayment">
            <div class="form-grid">
                @foreach($errors->getMessages() as $field=>$messages)@if(str_starts_with($field,'draft.'))@foreach($messages as $message)<p class="error wide" role="alert">{{ $message }}</p>@endforeach @endif @endforeach
                <x-form-field label="Clínica de la rendición" model="draft.clinic_id" type="select" :live="true"><option value="">Seleccioná una clínica</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Fecha del pago realizado" model="draft.date" type="date"/>
                <x-form-field label="IOMA incluido ($ · opcional)" model="draft.ioma" inputmode="decimal" hint="Se suma al total entregado de la hoja."/>
                <x-form-field label="Particulares incluidos ($ · opcional)" model="draft.private" inputmode="decimal" hint="Se suma al total entregado de la hoja."/>
                <x-form-field label="Referencia de hoja o pago (opcional)" model="draft.reference" :wide="true"/>
                <x-form-field label="Observaciones de la rendición (opcional)" model="draft.notes" type="textarea" :wide="true"/>
                <div class="notice wide"><p>Solo se muestran <strong>períodos cobrados</strong> con comisión pendiente de esta clínica. Al seleccionar un período se precarga la base cobrada y la comisión sugerida (editable antes de confirmar).</p><p>Cada comisión se paga completa; podés rendir solo parte del conjunto de facturas. Cambiar de clínica vacía la selección.</p></div>
                <section class="wide" aria-label="Facturas con comisión pendiente"><h3>Períodos cobrados pendientes</h3>
                    @if($pending)
                        <div class="table-toolbar document-toolbar" style="padding:0 0 12px 0;border:0">
                            <label class="filter-label"><span class="filter-caption">Filtrar por transferencia cobrada</span><select class="form-select" wire:model.live="pendingBankId" aria-label="Filtrar por transferencia cobrada"><option value="">Todas las transferencias cobradas ({{ $pendingBanks->count() }})</option>@foreach($pendingBanks as $bankOption)<option value="{{ $bankOption->cob_id }}">{{ $bankOption->cob_fecha_acreditacion->format('d/m/Y') }} · OP {{ $bankOption->cob_op_numero }} ($ {{ App\Services\ExactDecimal::display($bankOption->cob_importe_neto_acreditado) }})</option>@endforeach</select></label>
                            <label class="search"><span class="filter-caption">Buscar paciente, factura o período</span><x-icon name="search"/><input class="form-control" type="search" wire:model.live.debounce.300ms="pendingSearch" placeholder="Apellido, período YYYY-MM, OP…"></label>
                        </div>
                        <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Selección de facturas para rendir"><table class="table table-vcenter"><thead><tr><th>Factura / período</th><th>Paciente / OS</th><th>Transferencia cobrada</th><th>Bruto / % histórico</th><th>Estado / acción</th></tr></thead><tbody>
                        @forelse($pending as $item)<tr wire:key="pending-commission-{{ $item['id'] }}"><td data-label="Factura / período"><strong>{{ $item['invoice'] }}</strong><small class="d-block muted">{{ $item['period'] }}</small></td><td data-label="Paciente / OS">{{ $item['patient'] }}<small class="d-block muted">{{ $item['coverage'] }}</small></td><td data-label="Transferencia cobrada">{{ $item['op'] ? 'OP '.$item['op'] : 'Por revisar' }}@if($item['bank_date'])<small class="d-block muted">{{ $item['bank_date'] }} · neto $ {{ App\Services\ExactDecimal::display($item['bank_net']) }}</small>@endif</td><td data-label="Bruto / % histórico">$ {{ App\Services\ExactDecimal::display($item['gross']) }}<small class="d-block muted">{{ $item['percentage'] ?? 'Por revisar' }}@if($item['percentage']!==null) % @endif</small></td><td data-label="Estado / acción">@if($item['issue'])<span class="error">{{ $item['issue'] }}</span>@elseif(in_array($item['id'],$invoiceIds,true))<span class="badge green">Seleccionada</span>@else<div class="row-actions"><span class="badge amber">Pendiente</span><button type="button" class="btn btn-outline-secondary btn-sm" wire:click="addInvoice({{ $item['id'] }})" aria-label="Seleccionar {{ $item['invoice'] }}">Seleccionar</button></div>@endif</td></tr>
                        @empty<tr><td colspan="5"><p class="muted">No hay facturas cobradas con comisión normal pendiente para esta clínica o filtro.</p></td></tr>@endforelse
                        </tbody></table></div><div class="app-pagination">{{ $pending->links() }}</div>
                    @else<p class="muted">Seleccioná la clínica para consultar sus períodos cobrados pendientes de comisión.</p>@endif
                </section>
                <section class="wide" aria-label="Comisiones seleccionadas"><div class="row-actions"><h3>{{ count($invoiceIds) }} {{ count($invoiceIds)===1?'comisión seleccionada':'comisiones seleccionadas' }}</h3>@if(count($invoiceIds))<button type="button" class="btn btn-outline-secondary" wire:click="$refresh" wire:loading.attr="disabled">Actualizar referencias</button>@endif</div>
                    @forelse($draftRows as $item)
                        <article class="card panel mb-3" wire:key="draft-commission-{{ $item['id'] }}">
                            <div class="row-actions"><strong>{{ $item['invoice'] }} · {{ $item['patient'] }} · {{ $item['period'] }}</strong><small class="muted">OP {{ $item['op'] }} @if($item['bank_date'])({{ $item['bank_date'] }})@endif</small><button type="button" class="btn btn-link text-button" wire:click="removeInvoice({{ $item['id'] }})" aria-label="Quitar {{ $item['invoice'] }}">Quitar</button></div>
                            @if($item['issue'])<p class="error" role="alert">{{ $item['issue'] }}</p>@endif
                            <div class="form-grid">
                                <label for="commission-base-{{ $item['id'] }}"><span>Base neta identificada ($)</span><input class="form-control" id="commission-base-{{ $item['id'] }}" type="text" inputmode="decimal" wire:model.live.debounce.300ms="entries.{{ $item['id'] }}.net_base" aria-label="Base neta de {{ $item['invoice'] }}"></label>
                                <label for="commission-amount-{{ $item['id'] }}"><span>Comisión final acordada ($)</span><input class="form-control" id="commission-amount-{{ $item['id'] }}" type="text" inputmode="decimal" wire:model.live.debounce.300ms="entries.{{ $item['id'] }}.amount" aria-label="Comisión final de {{ $item['invoice'] }}"></label>
                                @php($draftBase=App\Services\ExactDecimal::canonical(is_string($entries[$item['id']]['net_base']??null)?$entries[$item['id']]['net_base']:''))
                                <p class="muted wide">Porcentaje histórico: {{ $item['percentage'] ?? 'Por revisar' }} %. Referencia exacta sin redondeo: @if($draftBase!==null && $item['percentage']!==null)$ {{ str_replace('.',',',App\Services\CommissionService::reference($draftBase,$item['percentage'])) }}@else ingresá una base válida.@endif</p>
                            </div>
                        </article>
                    @empty<p class="muted">Agregá los períodos cobrados que vas a incluir en este pago. Los demás conservarán su comisión pendiente.</p>@endforelse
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
