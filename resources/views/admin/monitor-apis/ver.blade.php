@extends('layouts.portal')

@section('titulo', $api->nome)

@php
  use App\Models\MonitorApis\ApiMonitorada as Api;
  use App\Models\MonitorApis\EndpointMonitorado;
  use App\Models\MonitorApis\IncidenteApi;
  $pct = fn ($v) => $v === null ? '—' : number_format($v, 2, ',', '.').'%';
  $ms = fn ($v) => $v === null ? '—' : number_format($v, 0, ',', '.').' ms';
  $fuso = config('oee.fuso_exibicao');
  $maxLat = max(1, (int) $serie->max('latencia_ms'));
@endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha"><a href="{{ route('admin.monitor-apis', ['aba' => 'apis']) }}">Monitoramento de APIs</a></p>
  <div class="mon-topo">
    <div>
      <h1>{{ $api->nome }} <span class="mon-etiquetas">@include('admin.monitor-apis._etiquetas', ['api' => $api])</span></h1>
      <p class="suave"><code>{{ $api->codigo }}</code> · <code>{{ $api->base_url }}</code></p>
    </div>
    <div class="mon-acoes">
      <form method="post" action="{{ route('admin.monitor-apis.verificar', $api) }}">@csrf<button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'atualizar']) Verificar agora</button></form>
      <a class="botao" href="{{ route('admin.monitor-apis.editar', $api) }}">Editar</a>
    </div>
  </div>

  <div class="kpis">
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'sinal'])</div>
      <div><span>Disponibilidade 24 h</span><strong>{{ $pct($r24['disponibilidade']) }}</strong><small>{{ $r24['total'] }} verificações</small></div></div>
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'calendario'])</div>
      <div><span>Disponibilidade 7 dias</span><strong>{{ $pct($r7['disponibilidade']) }}</strong><small>{{ $r7['total'] }} verificações</small></div></div>
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'cronometro'])</div>
      <div><span>Latência p95 (24 h)</span><strong>{{ $ms($r24['p95']) }}</strong><small>média {{ $ms($r24['media']) }}</small></div></div>
    <div class="kpi"><div @class(['kpi-icone', 'alerta' => $api->cert_expira_em && $api->cert_expira_em->lt(now()->addDays(config('apis.monitor.cert_alerta_dias')))])>@include('layouts.partials.icone', ['nome' => 'escudo'])</div>
      <div><span>Certificado TLS</span><strong>{{ $api->cert_expira_em ? $api->cert_expira_em->setTimezone($fuso)->format('d/m/Y') : '—' }}</strong><small>{{ $api->cert_verificado_em ? 'lido ' : 'ainda não lido' }}@if ($api->cert_verificado_em)@dataHora($api->cert_verificado_em)@endif</small></div></div>
  </div>
</section>

<div class="mon-duas">
  <section class="cartao">
    <h2>Dados</h2>
    <dl class="api-dados">
      <div><dt>Origem</dt><dd>{{ Api::SISTEMAS[$api->sistema_origem] ?? $api->sistema_origem }} · {{ Api::AMBIENTES[$api->ambiente] ?? $api->ambiente }}{{ $api->versao ? ' · '.$api->versao : '' }}</dd></div>
      <div><dt>Criticidade</dt><dd>{{ Api::CRITICIDADES[$api->criticidade] ?? $api->criticidade }}</dd></div>
      <div><dt>Responsável</dt><dd>{{ $api->nomeResponsavel() ?? 'não informado' }}{{ $api->emailResponsavel() ? ' — '.$api->emailResponsavel() : '' }}</dd></div>
      <div><dt>Autenticação</dt><dd>{{ Api::AUTENTICACOES[$api->auth_tipo] ?? $api->auth_tipo }} · credencial do monitor {{ $api->temSegredo() ? ($api->segredo() === null ? 'cadastrada, mas NÃO abre (informe de novo)' : 'cadastrada') : 'não cadastrada' }}</dd></div>
      <div><dt>LGPD</dt><dd>{{ $api->dados_pessoais ? 'Trata dados pessoais' : 'Sem dados pessoais' }}</dd></div>
      <div><dt>Incidente</dt><dd>depois de {{ $api->falhas_para_incidente }} falha(s) seguida(s){{ $api->validar_tls ? '' : ' · certificado NÃO conferido' }}</dd></div>
      @if ($api->limite_req_min)<div><dt>Limite desejado</dt><dd>{{ number_format($api->limite_req_min, 0, ',', '.') }} req/min (informativo)</dd></div>@endif
      @if ($api->documentacao_url)<div><dt>Documentação</dt><dd><a href="{{ $api->documentacao_url }}" target="_blank" rel="noopener noreferrer">{{ $api->documentacao_url }}</a></dd></div>@endif
      @if ($api->openapi_url)<div><dt>OpenAPI</dt><dd><a href="{{ $api->openapi_url }}" target="_blank" rel="noopener noreferrer">{{ $api->openapi_url }}</a></dd></div>@endif
      @if ($api->descontinuacao_em)<div><dt>Descontinuação</dt><dd>{{ $api->descontinuacao_em->format('d/m/Y') }}</dd></div>@endif
    </dl>
    @if ($api->descricao)<p class="suave">{{ $api->descricao }}</p>@endif
  </section>

  <section class="cartao">
    <h2>Últimas verificações</h2>
    @if ($serie->isEmpty())
      <p class="suave">Nenhuma verificação ainda. Use "Verificar agora" ou espere o agendador (a cada minuto, pelo intervalo de cada endpoint).</p>
    @else
      <div class="mon-serie" role="img" aria-label="Últimas {{ $serie->count() }} verificações: altura = tempo de resposta, vermelho = falha">
        @foreach ($serie as $v)
          <i @class(['falha' => ! $v->ok]) style="height: {{ $v->ok ? max(6, round(((int) $v->latencia_ms) / $maxLat * 100)) : 100 }}%"
            title="{{ $v->executado_em->setTimezone($fuso)->format('d/m H:i:s') }}: {{ $v->ok ? 'OK' : 'falha' }}, {{ $v->latencia_ms }} ms{{ $v->erro ? ' — '.$v->erro : '' }}"></i>
        @endforeach
      </div>
      <div class="rolagem" tabindex="0" role="region" aria-label="Últimas verificações">
      <table class="tabela">
        <thead><tr><th>Quando</th><th>Endpoint</th><th>Resultado</th><th class="num">Tempo</th></tr></thead>
        <tbody>
        @foreach ($verificacoes as $v)
          <tr><td>{{ $v->executado_em->setTimezone($fuso)->format('d/m H:i:s') }}</td><td><code>{{ $v->endpoint?->metodo }} {{ $v->endpoint?->caminho }}</code></td>
            <td><span class="etiqueta {{ $v->ok ? 'wm-ok' : 'wm-erro' }}">{{ $v->ok ? 'OK' : 'Falha' }}</span> <small class="suave">{{ $v->erro }}</small></td>
            <td class="num">{{ $ms($v->latencia_ms) }}</td></tr>
        @endforeach
        </tbody>
      </table>
      </div>
    @endif
  </section>
</div>

<section class="cartao" id="endpoints">
  <h2>Endpoints monitorados</h2>
  <div class="rolagem" tabindex="0" role="region" aria-label="Endpoints">
  <table class="tabela">
    <thead><tr><th>Método</th><th>Caminho</th><th>Espera</th><th>Intervalo</th><th>Tempo máx.</th><th>Lento acima de</th><th>Monitorar</th><th>Último</th><th></th></tr></thead>
    <tbody>
    @forelse ($api->endpoints as $e)
      <tr>
        <td>{{ $e->metodo }}</td>
        <td><code>{{ $e->caminho }}</code>@if ($e->descricao)<br><small class="suave">{{ $e->descricao }}</small>@endif</td>
        <td>HTTP {{ $e->status_esperado }}</td><td>{{ $e->intervalo_min }} min</td><td>{{ $e->timeout_s }} s</td>
        <td>{{ $e->latencia_alerta_ms ? $ms($e->latencia_alerta_ms) : '—' }}</td>
        <td>{{ $e->monitorar ? 'Sim' : 'Não' }}</td>
        <td>@if ($e->ultimo_ok === null)<span class="etiqueta wm-neutro">—</span>
          @elseif ($e->ultimo_ok)<span class="etiqueta wm-ok">OK</span>
          @else<span class="etiqueta wm-erro">Falha ×{{ $e->falhas_seguidas }}</span>@endif
          @if ($e->ultima_verificacao_em)<br><small class="suave">@dataHora($e->ultima_verificacao_em)</small>@endif</td>
        <td>
          <details class="api-suspender">
            <summary class="botao pequeno secundario">Editar</summary>
            <form method="post" action="{{ route('admin.monitor-apis.endpoints.atualizar', [$api, $e]) }}" class="api-suspender-form">@csrf @method('PUT')
              @include('admin.monitor-apis._campos-endpoint', ['e' => $e])
              <button class="botao pequeno" type="submit">Salvar</button>
            </form>
            <form method="post" action="{{ route('admin.monitor-apis.endpoints.remover', [$api, $e]) }}" data-confirmar-envio="Remover o endpoint {{ $e->caminho }}? O histórico das verificações fica." class="mon-remover">@csrf
              <button class="botao pequeno perigo" type="submit">Remover</button></form>
          </details>
        </td>
      </tr>
    @empty
      <tr><td colspan="9" class="suave">Nenhum endpoint: inclua ao menos um (ex.: <code>/health</code>) para a API ser verificada.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <details class="mon-bloco">
    <summary class="botao secundario">Incluir endpoint</summary>
    <form method="post" action="{{ route('admin.monitor-apis.endpoints.salvar', $api) }}" class="campos mon-form">@csrf
      @include('admin.monitor-apis._campos-endpoint', ['e' => new EndpointMonitorado(['metodo' => 'GET', 'status_esperado' => 200, 'timeout_s' => 10, 'intervalo_min' => 5, 'monitorar' => true])])
      <div><button class="botao" type="submit">Incluir</button></div>
    </form>
  </details>
</section>

<div class="mon-duas">
  <section class="cartao">
    <h2>Tráfego (24 h, enviado pela API)</h2>
    @if ($trafego['total'])
      <p>{{ number_format($trafego['total'], 0, ',', '.') }} requisições · 4xx: {{ $trafego['erros_4xx'] }} · 5xx: {{ $trafego['erros_5xx'] }} · p95: {{ $ms($trafego['p95']) }}</p>
      <table class="tabela"><thead><tr><th>Consumidor</th><th class="num">Requisições</th></tr></thead><tbody>
        @foreach ($trafego['por_consumidor'] as $n => $q)<tr><td>{{ $n }}</td><td class="num">{{ $q }}</td></tr>@endforeach
      </tbody></table>
      <table class="tabela"><thead><tr><th>Caminho</th><th class="num">Requisições</th></tr></thead><tbody>
        @foreach ($trafego['por_caminho'] as $n => $q)<tr><td><code>{{ $n }}</code></td><td class="num">{{ $q }}</td></tr>@endforeach
      </tbody></table>
    @else
      <p class="suave">Sem acessos recebidos. Veja a aba <a href="{{ route('admin.monitor-apis', ['aba' => 'integracao']) }}">Integração</a> para a API enviar os seus acessos.</p>
    @endif
  </section>

  <section class="cartao">
    <h2>Chaves</h2>
    <table class="tabela">
      <thead><tr><th>Prefixo</th><th>Tipo</th><th>Consumidor</th><th>Situação</th><th>Vale até</th></tr></thead>
      <tbody>
      @forelse ($api->chaves as $c)
        <tr><td><code>{{ $c->prefixo }}</code></td><td>{{ $c->tipo === 'consumo' ? 'Consumo' : 'Telemetria' }}</td><td>{{ $c->consumidor?->nome ?? '—' }}</td>
          <td><span class="etiqueta {{ $c->ativa() ? 'wm-ok' : 'wm-neutro' }}">{{ ucfirst($c->situacao()) }}</span></td>
          <td>{{ $c->expira_em ? $c->expira_em->setTimezone($fuso)->format('d/m/Y') : 'sem validade' }}</td></tr>
      @empty
        <tr><td colspan="5" class="suave">Nenhuma chave.</td></tr>
      @endforelse
      </tbody>
    </table>
    <p><a href="{{ route('admin.monitor-apis', ['aba' => 'chaves']) }}">{{ $podeChaves ? 'Emitir ou revogar chaves' : 'Ver todas as chaves' }}</a></p>
  </section>
</div>

<div class="mon-duas">
  <section class="cartao">
    <h2>Incidentes</h2>
    @forelse ($api->incidentes as $i)
      <div class="mon-incidente">
        <p><span class="etiqueta {{ $i->aberto() ? 'wm-erro' : 'wm-neutro' }}">{{ $i->aberto() ? 'Aberto' : 'Encerrado' }}</span>
          @dataHora($i->aberto_em) · {{ IncidenteApi::TIPOS[$i->tipo] ?? $i->tipo }} — {{ $i->resumo }}</p>
        @include('admin.monitor-apis._incidente-acoes', ['i' => $i])
      </div>
    @empty
      <p class="suave">Nenhum incidente.</p>
    @endforelse
  </section>
  <section class="cartao">
    <h2>Histórico de alterações</h2>
    @forelse ($historico as $h)
      <p class="mon-pequeno">@dataHora($h->data_hora) · {{ $h->usuario_id ? ($nomes[(int) $h->usuario_id] ?? '—') : 'Sistema' }} · {{ $h->acao }} — {{ $h->resumo }}</p>
    @empty
      <p class="suave">Sem registros.</p>
    @endforelse
  </section>
</div>
@endsection
