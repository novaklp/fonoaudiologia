@props(['receipt', 'at' => null])
@php($term = app(App\Services\ReceiptQueueService::class)->classify($receipt, $at ?? app(App\Services\ReceiptQueueService::class)->instant()))
@if(in_array($receipt->rec_estado,['enviado','confirmado'],true))<span class="badge green">{{ App\Services\ReceiptTaskService::STATES[$receipt->rec_estado] }}</span>
@elseif($term === 'incomplete')<span class="badge amber">Plazo por revisar</span>
@elseif($term === 'elapsed')<span class="badge amber">Plazo transcurrido</span>
@else<span class="badge green">Dentro de plazo</span>@endif
@if($receipt->rec_fecha_limite)<small>{{ $receipt->rec_fecha_limite->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</small>@endif
