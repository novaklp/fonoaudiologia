@props(['collection'])
@php($receiptDeadline=app(App\Services\ReceiptDeadline::class)->inspect($collection))
<section class="detail-context" aria-label="Plazo histórico del recibo">
    <h3>Plazo de recibo</h3>
    @if($receiptDeadline['state']==='not_required')
        <p class="muted mb-0">La cobertura no exigía recibo según los datos conservados al registrar esta acreditación.</p>
    @elseif($receiptDeadline['deadline'])
        <p><strong>Fecha límite: {{ $receiptDeadline['deadline']->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</strong>
            <span class="badge {{ $receiptDeadline['state']==='elapsed'?'amber':'green' }}">{{ $receiptDeadline['state']==='elapsed'?'Plazo transcurrido':'Dentro del plazo' }}</span>
        </p>
        <p class="muted">{{ $receiptDeadline['hours'] }} horas corridas desde la acreditación, incluidos fines de semana. Horario del consultorio.</p>
        <p class="muted mb-0">Esta fecha no confirma envío ni recepción. El seguimiento de entrega se registra desde el módulo Recibos.</p>
    @else
        <p class="muted mb-0">No se puede calcular la fecha límite: falta el requisito histórico, un plazo válido o la hora de acreditación. No se sustituyen por la configuración actual ni se supone una hora.</p>
    @endif
</section>
<x-receipt-delivery :collection="$collection"/>
