@extends('layouts.portal')

@section('titulo', 'Monitoramento de APIs')

@php
  use App\Models\MonitorApis\ApiMonitorada as Api;
  use App\Models\MonitorApis\ChaveApi;
  use App\Models\MonitorApis\ConsumidorApi;
  use App\Models\MonitorApis\IncidenteApi;
  $pct = fn ($v) => $v === null ? '—' : number_format($v, 2, ',', '.').'%';
  $ms = fn ($v) => $v === null ? '—' : number_format($v, 0, ',', '.').' ms';
  $nivel = ['alta' => 'wm-erro', 'media' => 'wm-alerta', 'baixa' => 'wm-info'];
  $rotuloNivel = ['alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];
  $situacaoChave = ['ativa' => 'wm-ok', 'expirada' => 'wm-alerta', 'revogada' => 'wm-neutro'];
@endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <div class="mon-topo">
    <div>
      <h1>Monitoramento de APIs</h1>
      <p>As APIs <strong>externas</strong> que a empresa usa ou publica (Protheus, Mercanet, site, portaria…): quem é o
        responsável, se estão no ar, quanto demoram, os incidentes e as chaves de quem consome. O monitor só observa: não
        fica no meio do tráfego. As APIs que o próprio portal oferece estão em
        <a href="{{ route('admin.apis') }}">Controle de APIs</a>.</p>
    </div>
    <a class="botao" href="{{ route('admin.monitor-apis.criar') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Nova API</a>
  </div>

  <div class="kpis">
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'sinal'])</div>
      <div><span>Disponibilidade 24 h</span><strong>{{ $pct($geral24['disponibilidade']) }}</strong><small>{{ number_format($geral24['total'], 0, ',', '.') }} verificações · 7 dias: {{ $pct($geral7['disponibilidade']) }}</small></div></div>
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'cronometro'])</div>
      <div><span>Latência p95 (24 h)</span><strong>{{ $ms($geral24['p95']) }}</strong><small>média {{ $ms($geral24['media']) }}</small></div></div>
    <div class="kpi"><div @class(['kpi-icone', 'alerta' => $abertos > 0])>@include('layouts.partials.icone', ['nome' => 'alerta'])</div>
      <div><span>Incidentes abertos</span><strong>{{ $abertos }}</strong><small>{{ $apis->whereIn('situacao', Api::MONITORADAS)->count() }} API(s) monitorada(s)</small></div></div>
    <div class="kpi"><div @class(['kpi-icone', 'alerta' => count($pontos) > 0])>@include('layouts.partials.icone', ['nome' => 'escudo'])</div>
      <div><span>Pontos de atenção</span><strong>{{ count($pontos) }}</strong><small>boas práticas</small></div></div>
  </div>
  @if (! $gatilho?->ativo)
    <p class="aviso" role="status">Os alertas pelo Teams estão desligados: ligue o gatilho "Incidente em API monitorada" em
      @if (auth()->user()->podeSeguranca())<a href="{{ route('admin.teams') }}">Segurança › Parâmetros do Teams</a>@else Segurança › Parâmetros do Teams @endif.
      O responsável de cada API também recebe por e-mail, se o SMTP estiver configurado.</p>
  @endif
</section>

<section class="cartao">
  <div class="abas" data-abas data-aba-inicial="{{ $aba }}">
    <div class="abas-lista" role="tablist" aria-label="Monitoramento de APIs">
      <button type="button" role="tab" data-aba="painel">Painel</button>
      <button type="button" role="tab" data-aba="apis">APIs <span class="abas-contador">{{ $apis->count() }}</span></button>
      <button type="button" role="tab" data-aba="incidentes">Incidentes <span class="abas-contador">{{ $abertos }}</span></button>
      <button type="button" role="tab" data-aba="chaves">Consumidores e chaves</button>
      <button type="button" role="tab" data-aba="integracao">Integração</button>
      <button type="button" role="tab" data-aba="historico">Histórico</button>
    </div>

    {{-- Painel: situação de cada API monitorada + pontos de atenção --}}
    <div class="abas-painel" role="tabpanel" data-painel="painel">
      @php $monitoradas = $apis->whereIn('situacao', Api::MONITORADAS); @endphp
      @if ($monitoradas->isEmpty())
        <p class="suave">Nenhuma API ativa ainda. <a href="{{ route('admin.monitor-apis.criar') }}">Cadastre a primeira</a>
          com um endpoint de saúde (ex.: <code>/health</code>) e a situação Ativa.</p>
      @else
        <div class="api-cartoes">
          @foreach ($monitoradas as $a)
            @php $r = $porApi[(int) $a->id] ?? null; @endphp
            <article @class(['api-cartao', 'suspensa' => $a->incidenteAberto])>
              <header><h2><a href="{{ route('admin.monitor-apis.ver', $a) }}">{{ $a->nome }}</a></h2>
                <span>@include('admin.monitor-apis._etiquetas', ['api' => $a])</span></header>
              <p class="suave"><code>{{ $a->codigo }}</code> · {{ Api::SISTEMAS[$a->sistema_origem] ?? $a->sistema_origem }} · {{ Api::AMBIENTES[$a->ambiente] ?? $a->ambiente }} · criticidade {{ mb_strtolower(Api::CRITICIDADES[$a->criticidade] ?? $a->criticidade) }}</p>
              @if ($a->incidenteAberto)<p class="aviso erro">Desde @dataHora($a->incidenteAberto->aberto_em): {{ $a->incidenteAberto->resumo }}</p>@endif
              <div class="numeros">
                <div><span>Disponib. 24 h</span><strong>{{ $pct($r['disponibilidade'] ?? null) }}</strong></div>
                <div><span>p95</span><strong>{{ $ms($r['p95'] ?? null) }}</strong></div>
                <div><span>Endpoints</span><strong>{{ $a->endpoints_count }}</strong></div>
              </div>
              <p class="suave mon-pequeno">Responsável: {{ $a->nomeResponsavel() ?? 'não informado' }}@if ($a->cert_expira_em) · certificado até {{ $a->cert_expira_em->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') }}@endif</p>
            </article>
          @endforeach
        </div>
      @endif

      <h2>Pontos de atenção</h2>
      @if ($pontos === [])
        <p class="suave">Nenhum: as APIs ativas seguem as boas práticas (responsável, autenticação, HTTPS, monitoramento, chaves com validade).</p>
      @else
        <div class="rolagem" tabindex="0" role="region" aria-label="Pontos de atenção">
        <table class="tabela">
          <thead><tr><th>Nível</th><th>API</th><th>O que olhar</th></tr></thead>
          <tbody>
          @foreach ($pontos as $p)
            <tr><td><span class="etiqueta {{ $nivel[$p['nivel']] }}">{{ $rotuloNivel[$p['nivel']] }}</span></td>
              <td><a href="{{ route('admin.monitor-apis.ver', $p['id']) }}">{{ $p['api'] }}</a></td><td>{{ $p['texto'] }}</td></tr>
          @endforeach
          </tbody>
        </table>
        </div>
      @endif
    </div>

    {{-- APIs: catálogo completo --}}
    <div class="abas-painel" role="tabpanel" data-painel="apis">
      <form method="get" class="filtros">
        <input type="hidden" name="aba" value="apis">
        <label>Buscar <input type="search" name="busca" value="{{ $busca }}" placeholder="nome, código ou endereço"></label>
        <label>Situação
          <select name="situacao" onchange="this.form.submit()"><option value="">Todas</option>
            @foreach (Api::SITUACOES as $v => $r)<option value="{{ $v }}" @selected(request('situacao') === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Origem
          <select name="origem" onchange="this.form.submit()"><option value="">Todas</option>
            @foreach (Api::SISTEMAS as $v => $r)<option value="{{ $v }}" @selected(request('origem') === $v)>{{ $r }}</option>@endforeach</select></label>
        <button class="botao secundario" type="submit">Filtrar</button>
      </form>
      <div class="rolagem" tabindex="0" role="region" aria-label="APIs cadastradas">
      <table class="tabela">
        <thead><tr><th>API</th><th>Origem</th><th>Ambiente</th><th>Situação</th><th>Criticidade</th><th>Responsável</th><th class="num">Endpoints</th><th class="num">Disponib. 24 h</th></tr></thead>
        <tbody>
        @forelse ($apis as $a)
          <tr data-href="{{ route('admin.monitor-apis.ver', $a) }}">
            <td><a href="{{ route('admin.monitor-apis.ver', $a) }}">{{ $a->nome }}</a><br><small class="suave"><code>{{ $a->codigo }}</code></small></td>
            <td>{{ Api::SISTEMAS[$a->sistema_origem] ?? $a->sistema_origem }}</td>
            <td>{{ Api::AMBIENTES[$a->ambiente] ?? $a->ambiente }}</td>
            <td>@include('admin.monitor-apis._etiquetas', ['api' => $a])</td>
            <td>{{ Api::CRITICIDADES[$a->criticidade] ?? $a->criticidade }}{{ $a->dados_pessoais ? ' · LGPD' : '' }}</td>
            <td>{{ $a->nomeResponsavel() ?? '—' }}</td>
            <td class="num">{{ $a->endpoints_count }}</td>
            <td class="num">{{ $pct($porApi[(int) $a->id]['disponibilidade'] ?? null) }}</td>
          </tr>
        @empty
          <tr><td colspan="8" class="suave">Nenhuma API encontrada.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>

    {{-- Incidentes --}}
    <div class="abas-painel" role="tabpanel" data-painel="incidentes">
      <form method="get" class="filtros">
        <input type="hidden" name="aba" value="incidentes">
        <label>Mostrar
          <select name="incidentes" onchange="this.form.submit()">
            @foreach (['abertos' => 'Abertos', 'fechados' => 'Encerrados', 'todos' => 'Todos'] as $v => $r)<option value="{{ $v }}" @selected($situacaoInc === $v)>{{ $r }}</option>@endforeach
          </select></label>
        <noscript><button class="botao" type="submit">Atualizar</button></noscript>
      </form>
      <div class="rolagem" tabindex="0" role="region" aria-label="Incidentes">
      <table class="tabela">
        <thead><tr><th>Aberto em</th><th>API</th><th>Tipo</th><th>Severidade</th><th>Resumo</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        @forelse ($incidentes as $i)
          <tr>
            <td>@dataHora($i->aberto_em)</td>
            <td>@if ($i->api)<a href="{{ route('admin.monitor-apis.ver', $i->api) }}">{{ $i->api->nome }}</a>@endif</td>
            <td>{{ IncidenteApi::TIPOS[$i->tipo] ?? $i->tipo }}</td>
            <td><span class="etiqueta {{ $nivel[$i->severidade] ?? 'wm-neutro' }}">{{ $rotuloNivel[$i->severidade] ?? $i->severidade }}</span></td>
            <td>{{ $i->resumo }}@if ($i->nota)<br><small class="suave">Nota: {{ $i->nota }}</small>@endif</td>
            <td>
              @if ($i->aberto())
                <span class="etiqueta wm-erro">Aberto</span>
                @if ($i->reconhecido_em)<br><small class="suave">reconhecido por {{ $i->reconhecidoPor?->nome }} @dataHora($i->reconhecido_em)</small>@endif
              @else
                <span class="etiqueta wm-neutro">Encerrado</span><br><small class="suave">@dataHora($i->fechado_em) · {{ $i->fechamento === 'automatico' ? 'voltou sozinho' : 'por '.($i->fechadoPor?->nome ?? '—') }}</small>
              @endif
            </td>
            <td>@include('admin.monitor-apis._incidente-acoes', ['i' => $i])</td>
          </tr>
        @empty
          <tr><td colspan="7" class="suave">Nenhum incidente {{ $situacaoInc === 'abertos' ? 'aberto' : '' }}.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      {{ $incidentes->links() }}
    </div>

    {{-- Consumidores e chaves --}}
    <div class="abas-painel" role="tabpanel" data-painel="chaves">
      <h2>Chaves</h2>
      <p class="suave">Cada chave vale para UMA API. A de <strong>consumo</strong> é de quem chama a API (nasce com validade de 1 ano se
        você não informar); a de <strong>telemetria</strong> é da própria API, para enviar os acessos e conferir as chaves de consumo
        (aba Integração). O valor completo aparece só na emissão: o portal guarda apenas o resumo (SHA-256).</p>
      @if ($podeChaves)
        <details class="mon-bloco">
          <summary class="botao secundario">Emitir chave</summary>
          <form method="post" action="{{ route('admin.monitor-apis.chaves.emitir') }}" class="campos mon-form">@csrf
            <label>API<select name="api_id" required data-busca="Buscar API…"><option value="">Escolha</option>
              @foreach ($apis->where('situacao', '!=', 'desativada') as $a)<option value="{{ $a->id }}">{{ $a->nome }} ({{ $a->codigo }})</option>@endforeach</select></label>
            <label>Tipo<select name="tipo" required>@foreach (ChaveApi::TIPOS as $v => $r)<option value="{{ $v }}">{{ $r }}</option>@endforeach</select></label>
            <label>Consumidor<select name="consumidor_id"><option value="">—</option>
              @foreach ($consumidores->where('ativo', true) as $c)<option value="{{ $c->id }}">{{ $c->nome }}</option>@endforeach</select></label>
            <label>Descrição<input name="descricao" maxlength="150" placeholder="ex.: integração de pedidos"></label>
            <label>Escopos<input name="escopos" maxlength="300" placeholder="pedidos:ler, pedidos:gravar (vazio = todos)"></label>
            <label>Vale até<input type="date" name="expira_em" min="{{ now()->addDay()->toDateString() }}"></label>
            <div><button class="botao" type="submit">Emitir</button></div>
          </form>
        </details>
      @else
        <p class="suave">Só o Administrador de Tecnologia emite e revoga chaves.</p>
      @endif
      <div class="rolagem" tabindex="0" role="region" aria-label="Chaves">
      <table class="tabela">
        <thead><tr><th>Prefixo</th><th>API</th><th>Tipo</th><th>Consumidor</th><th>Escopos</th><th>Situação</th><th>Vale até</th><th>Último uso</th><th>Emitida</th><th></th></tr></thead>
        <tbody>
        @forelse ($chaves as $c)
          <tr>
            <td><code>{{ $c->prefixo }}</code>@if ($c->descricao)<br><small class="suave">{{ $c->descricao }}</small>@endif</td>
            <td>{{ $c->api?->nome }}</td>
            <td>{{ $c->tipo === 'consumo' ? 'Consumo' : 'Telemetria' }}</td>
            <td>{{ $c->consumidor?->nome ?? '—' }}</td>
            <td>{{ $c->escopos ?: 'todos' }}</td>
            <td><span class="etiqueta {{ $situacaoChave[$c->situacao()] }}">{{ ucfirst($c->situacao()) }}</span>
              @if ($c->revogada_em)<br><small class="suave">por {{ $c->revogadaPor?->nome }} @dataHora($c->revogada_em)</small>@endif</td>
            <td>{{ $c->expira_em ? $c->expira_em->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') : 'sem validade' }}</td>
            <td>@if ($c->ultimo_uso_em)@dataHora($c->ultimo_uso_em)@else<span class="suave">nunca</span>@endif</td>
            <td>@dataHora($c->criado_em)<br><small class="suave">{{ $c->criadoPor?->nome }}</small></td>
            <td>@if ($podeChaves && $c->situacao() !== 'revogada')
              <form method="post" action="{{ route('admin.monitor-apis.chaves.revogar', $c) }}" data-confirmar-envio="Revogar a chave {{ $c->prefixo }}? Ela deixa de valer na hora.">@csrf
                <button class="botao pequeno perigo" type="submit">Revogar</button></form>@endif</td>
          </tr>
        @empty
          <tr><td colspan="10" class="suave">Nenhuma chave emitida.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>

      <h2>Consumidores</h2>
      <details class="mon-bloco">
        <summary class="botao secundario">Novo consumidor</summary>
        <form method="post" action="{{ route('admin.monitor-apis.consumidores.incluir') }}" class="campos mon-form">@csrf
          <label>Nome<input name="nome" maxlength="150" required></label>
          <label>Tipo<select name="tipo">@foreach (ConsumidorApi::TIPOS as $v => $r)<option value="{{ $v }}">{{ $r }}</option>@endforeach</select></label>
          <label>Contato<input name="contato_nome" maxlength="120"></label>
          <label>E-mail do contato<input type="email" name="contato_email" maxlength="160"></label>
          <label class="mon-largo">Observação<input name="observacao" maxlength="2000"></label>
          <div><button class="botao" type="submit">Incluir</button></div>
        </form>
      </details>
      <div class="rolagem" tabindex="0" role="region" aria-label="Consumidores">
      <table class="tabela">
        <thead><tr><th>Nome</th><th>Tipo</th><th>Contato</th><th class="num">Chaves</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        @forelse ($consumidores as $c)
          <tr>
            <td>{{ $c->nome }}@if ($c->observacao)<br><small class="suave">{{ $c->observacao }}</small>@endif</td>
            <td>{{ ConsumidorApi::TIPOS[$c->tipo] ?? $c->tipo }}</td>
            <td>{{ $c->contato_nome }} {{ $c->contato_email }}</td>
            <td class="num">{{ $c->chaves_count }}</td>
            <td><span class="etiqueta {{ $c->ativo ? 'wm-ok' : 'wm-neutro' }}">{{ $c->ativo ? 'Ativo' : 'Desativado' }}</span></td>
            <td>
              <details class="api-suspender">
                <summary class="botao pequeno secundario">Editar</summary>
                <form method="post" action="{{ route('admin.monitor-apis.consumidores.atualizar', $c) }}" class="api-suspender-form">@csrf @method('PUT')
                  <label>Nome<input name="nome" maxlength="150" required value="{{ $c->nome }}"></label>
                  <label>Tipo<select name="tipo">@foreach (ConsumidorApi::TIPOS as $v => $r)<option value="{{ $v }}" @selected($c->tipo === $v)>{{ $r }}</option>@endforeach</select></label>
                  <label>Contato<input name="contato_nome" maxlength="120" value="{{ $c->contato_nome }}"></label>
                  <label>E-mail<input type="email" name="contato_email" maxlength="160" value="{{ $c->contato_email }}"></label>
                  <label>Observação<input name="observacao" maxlength="2000" value="{{ $c->observacao }}"></label>
                  <label class="mon-check"><input type="checkbox" name="ativo" value="1" @checked($c->ativo)> Ativo</label>
                  <button class="botao pequeno" type="submit">Salvar</button>
                </form>
              </details>
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="suave">Nenhum consumidor cadastrado.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>

    {{-- Integração --}}
    <div class="abas-painel" role="tabpanel" data-painel="integracao">
      <p>Cada API usa a sua <strong>chave de telemetria</strong> (aba Consumidores e chaves, tipo "Telemetria") no cabeçalho
        <code>Authorization: Bearer</code>. Nunca envie a query string nem dados pessoais: o portal descarta a query string, mas
        o melhor é nem sair da API. Limite: 120 chamadas por minuto. Falha no envio nunca deve derrubar a rotina da API.</p>
      <h2>1. Enviar os acessos (até {{ config('apis.monitor.telemetria_max_eventos') }} por chamada)</h2>
<pre class="mon-codigo">POST {{ $base }}/telemetria
Authorization: Bearer alb_xxxxxxxx_...
Content-Type: application/json

{ "eventos": [
  { "metodo": "GET", "caminho": "/pedidos/123", "status": 200,
    "latencia_ms": 87, "consumidor": "mercanet", "ip": "10.0.0.5" } ] }

→ 202 {"aceitos": 1}</pre>
      <h2>2. Conferir uma chave de consumo (opcional)</h2>
<pre class="mon-codigo">POST {{ $base }}/chaves/validar
Authorization: Bearer &lt;chave de telemetria da sua API&gt;

{ "chave": "alb_xxxxxxxx_...", "escopo": "pedidos:ler" }
→ { "valida": true, "consumidor": "Mercanet", "escopos": ["pedidos:ler"], "expira_em": "..." }</pre>
      <p class="suave">Assim, revogar a chave aqui passa a valer na API. Guarde o resultado por poucos minutos para não depender do portal a cada chamada.</p>
      <h2>Exemplo Protheus (TLPP, FWRest)</h2>
<pre class="mon-codigo">Static Function EnvTelem(cMetodo, cCaminho, nStatus, nMs)
    Local oRest := FWRest():New("{{ url('/') }}")
    Local cJson := '{"eventos":[{"metodo":"' + cMetodo + '","caminho":"' + cCaminho + ;
                   '","status":' + cValToChar(nStatus) + ',"latencia_ms":' + cValToChar(nMs) + '}]}'
    Local aHead := {"Content-Type: application/json", "Authorization: Bearer " + GetMV("MV_APIMONTK")}
    oRest:SetPath("/oee/api/monitor/v1/telemetria")
    oRest:SetPostParams(cJson)
    oRest:Post(aHead)   // falha na telemetria nunca deve derrubar a rotina
Return</pre>
      <p class="suave">Guarde a chave num parâmetro (SX6), nunca no fonte.</p>
    </div>

    {{-- Histórico (trilha de alterações; nunca apagada) --}}
    <div class="abas-painel" role="tabpanel" data-painel="historico">
      <div class="rolagem" tabindex="0" role="region" aria-label="Histórico de alterações">
      <table class="tabela">
        <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>O quê</th><th>IP</th></tr></thead>
        <tbody>
        @forelse ($historico as $h)
          <tr><td>@dataHora($h->data_hora)</td><td>{{ $h->usuario_id ? ($nomes[(int) $h->usuario_id] ?? '—') : 'Sistema' }}</td>
            <td>{{ $h->acao }}</td><td>{{ $h->resumo }}</td><td>{{ $h->ip }}</td></tr>
        @empty
          <tr><td colspan="5" class="suave">Nada registrado ainda.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      {{ $historico->links() }}
    </div>
  </div>
</section>
@endsection
