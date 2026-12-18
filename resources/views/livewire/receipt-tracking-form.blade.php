@if($showTracking && $current)
<div class="app-backdrop" x-data @keydown.escape.window="$wire.show({{ $current->rec_id }})">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="receipt-tracking-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <h2 id="receipt-tracking-title">Entrega de recibo · {{ $current->fac->identificacion }}</h2>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="show({{ $current->rec_id }})" aria-label="Cerrar registro de entrega"><x-icon name="x"/></button>
        </div>
        <form wire:submit="saveTracking">
            <div class="form-grid">
                @error('tracking.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                @error('tracking.token')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                <x-form-field label="Situación del recibo" model="tracking.state" type="select">
                    <option value="enviado">Enviado</option>
                    @if($current->rec_estado === 'enviado')<option value="confirmado">Confirmado por la obra social</option>@endif
                </x-form-field>
                <x-form-field label="Fecha y hora local" model="tracking.date" type="datetime-local"/>
                <x-form-field label="Canal" model="tracking.channel" type="select">
                    <option value="">Seleccioná el canal</option><option value="email">Email</option><option value="portal">Portal</option><option value="presencial_postal">Presencial / correo postal</option>
                </x-form-field>
                <x-form-field label="Destino (email, URL del portal o dirección)" model="tracking.destination"/>
                <x-form-field label="Observación de entrega (opcional)" model="tracking.notes" type="textarea" :wide="true"/>
                <div class="notice wide"><p>Registrá la entrega realizada fuera del sistema. La confirmación se registra solo cuando la obra social la informa. La constancia adjunta es opcional y se conserva en Archivos del recibo.</p><p>Guardar no envía correos ni carga archivos al portal; conserva el evento y su usuario sin modificar la factura ni el cobro.</p></div>
            </div>
            <div class="modal-footer form-actions">
                <button type="button" class="btn btn-outline-secondary" wire:click="show({{ $current->rec_id }})">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveTracking">Guardar entrega</button>
            </div>
        </form>
    </section>
</div>
@endif
