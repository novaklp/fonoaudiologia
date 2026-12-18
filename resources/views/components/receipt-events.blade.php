@props(['events'])
<section class="detail-context" aria-label="Historial de entrega del recibo">
    <h3>Envíos y confirmaciones</h3>
    @forelse($events as $event)
        <article class="history-entry">
            <strong>{{ App\Services\ReceiptTrackingService::EVENT_LABELS[$event->rce_estado] ?? App\Services\ReceiptTaskService::STATES[$event->rce_estado] }}</strong>
            <p class="muted">{{ $event->rce_fecha->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }} · {{ ['email' => 'Email', 'portal' => 'Portal', 'presencial_postal' => 'Presencial / correo postal'][$event->rce_canal] ?? $event->rce_canal }} · {{ $event->autor?->usu_nombre }}</p>
            <p>{{ $event->rce_destino }}</p>
            @if($event->rce_observaciones)<p>{{ $event->rce_observaciones }}</p>@endif
        </article>
    @empty
        <p class="muted">Sin eventos de entrega registrados. Los antecedentes anteriores no se completan automáticamente.</p>
    @endforelse
    <div class="app-pagination">{{ $events->links() }}</div>
</section>
