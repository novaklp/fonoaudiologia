@props(['receipt'])
@if(in_array($receipt->rec_estado,['enviado','confirmado'],true))<span class="badge green">{{ App\Services\ReceiptTaskService::STATES[$receipt->rec_estado] }}</span>
@elseif(!$receipt->rec_fecha_limite)<span class="badge amber">Plazo por revisar</span>
@elseif(now('UTC')->greaterThan($receipt->rec_fecha_limite))<span class="badge amber">Plazo transcurrido</span>
@else<span class="badge green">Dentro de plazo</span>@endif
@if($receipt->rec_fecha_limite)<small>{{ $receipt->rec_fecha_limite->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</small>@endif
