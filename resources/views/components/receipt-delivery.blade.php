@props(['collection'])
@if(($collection->cob_contexto['requiere_recibo'] ?? null) === true)
@php($channel = $collection->cob_contexto['recibo_canal'] ?? null)
<section class="detail-context" aria-label="Entrega histórica del recibo"><h3>Entrega del recibo</h3><dl class="detail-grid"><div><dt>Canal al acreditar</dt><dd>{{ ['portal'=>'Portal de la obra social','email'=>'Email','presencial_postal'=>'Presencial / correo postal'][$channel ?? ''] ?? 'Sin canal histórico registrado' }}</dd></div><div><dt>Destino conservado</dt><dd>{{ $collection->cob_contexto['recibo_destino'] ?? 'Por definir' }}</dd></div></dl><p><strong>Instrucciones conservadas:</strong> {{ $collection->cob_contexto['recibo_instrucciones'] ?? 'Sin instrucciones registradas' }}</p><p class="muted mb-0">Estos datos corresponden a la acreditación. No confirman envío o recepción.</p></section>
@endif
