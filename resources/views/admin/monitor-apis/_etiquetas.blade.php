{{-- Etiqueta da situação de uma API monitorada (parâmetro: $api) e, se houver, a do incidente aberto. --}}
@php
  $cor = ['ativa' => 'wm-ok', 'depreciada' => 'wm-alerta', 'rascunho' => 'wm-neutro', 'desativada' => 'wm-neutro'][$api->situacao] ?? 'wm-neutro';
@endphp
<span class="etiqueta {{ $cor }}">{{ \App\Models\MonitorApis\ApiMonitorada::SITUACOES[$api->situacao] ?? $api->situacao }}</span>
@if ($api->incidenteAberto)<span class="etiqueta wm-erro" title="{{ $api->incidenteAberto->resumo }}">Incidente aberto</span>@endif
