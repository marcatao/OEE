@extends('layouts.portal')

@section('titulo', 'Controle de APIs')

@php
  use App\Support\Formato;
  $sit = fn (string $chave) => $situacoes[$chave] ?? ['ativo' => true, 'motivo' => null, 'em' => null, 'por' => null];
  $maxCol = max(1, collect($grafico)->max('chamadas'));
  $passoRotulo = (int) ceil(count($grafico) / 12);
  $ms = fn ($v) => $v === null ? '—' : number_format($v, 0, ',', '.').' ms';
  $n = fn ($v) => number_format((int) $v, 0, ',', '.');
  // Lista longa de perfis/permissões: os 3 primeiros e "+ N" (a lista inteira fica no title).
  $resumo = fn (array $l) => implode(', ', array_slice($l, 0, 3)).(count($l) > 3 ? ' + '.(count($l) - 3).' outros' : '');
  $totalChamadas = collect($porApi)->sum('chamadas');
  $totalErros = collect($porApi)->sum('erros');
@endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Controle de APIs</h1>
  <p>As APIs que o portal oferece a outros sistemas: quem usa, quanto, com que erros e quanto tempo leva. Suspender uma API
    (ou um endpoint) faz quem chamar receber <strong>503</strong> com o motivo, na hora, até você reativar. Horários no fuso local.</p>

  <form method="get" class="filtros">
    <label>Período
      <select name="dias" onchange="this.form.submit()">
        @foreach ($periodos as $valor => $rotulo)<option value="{{ $valor }}" @selected($dias === $valor)>{{ $rotulo }}</option>@endforeach
      </select>
    </label>
    <input type="hidden" name="aba" value="{{ $aba }}">
    @if ($api)<input type="hidden" name="api" value="{{ $api }}">@endif
    <noscript><button class="botao" type="submit">Atualizar</button></noscript>
  </form>

  <div class="kpis">
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'sinal'])</div>
      <div><span>Chamadas no período</span><strong>{{ $n($totalChamadas) }}</strong><small>{{ count($catalogo) }} APIs · {{ count($endpoints) }} endpoints</small></div></div>
    <div class="kpi"><div @class(['kpi-icone', 'alerta' => $totalErros > 0])>@include('layouts.partials.icone', ['nome' => 'alerta'])</div>
      <div><span>Respostas com erro</span><strong>{{ $n($totalErros) }}</strong><small>{{ $totalChamadas ? number_format($totalErros / $totalChamadas * 100, 1, ',', '.') : '0' }}% das chamadas</small></div></div>
    <div class="kpi"><div @class(['kpi-icone', 'alerta' => collect($situacoes)->contains(fn ($s) => ! $s['ativo'])])>@include('layouts.partials.icone', ['nome' => 'escudo'])</div>
      <div><span>Suspensos agora</span><strong>{{ collect($situacoes)->filter(fn ($s) => ! $s['ativo'])->count() }}</strong><small>APIs ou endpoints</small></div></div>
  </div>
</section>

<section class="cartao">
  <div class="abas" data-abas data-aba-inicial="{{ $aba }}">
    <div class="abas-lista" role="tablist" aria-label="Controle de APIs">
      <button type="button" role="tab" data-aba="visao">Visão geral</button>
      <button type="button" role="tab" data-aba="endpoints">Endpoints <span class="abas-contador">{{ count($endpoints) }}</span></button>
      <button type="button" role="tab" data-aba="erros">Erros <span class="abas-contador">{{ $erros->total() }}</span></button>
      <button type="button" role="tab" data-aba="historico">Histórico</button>
    </div>

    {{-- Visão geral: um cartão por API --}}
    <div class="abas-painel" role="tabpanel" data-painel="visao">
      <div class="api-cartoes">
      @foreach ($catalogo as $chave => $a)
        @php $s = $sit("api:{$chave}"); $u = $porApi[$chave] ?? null; @endphp
        <article @class(['api-cartao', 'suspensa' => ! $s['ativo']])>
          <header>
            <h2>{{ $a['nome'] }}</h2>
            <span class="etiqueta {{ $s['ativo'] ? 'situacao-online' : 'api-suspensa' }}">{{ $s['ativo'] ? 'Ativa' : 'Suspensa' }}</span>
          </header>
          <p class="suave">{{ $a['descricao'] }}</p>
          @unless ($s['ativo'])
            <p class="aviso erro">Suspensa @dataHora($s['em']){{ $s['por'] ? ' por '.$s['por'] : '' }}: {{ $s['motivo'] }}</p>
          @endunless
          <div class="numeros">
            <div><span>Chamadas</span><strong>{{ $n($u['chamadas'] ?? 0) }}</strong></div>
            <div><span>Erros</span><strong @class(['erro' => ($u['erros'] ?? 0) > 0])>{{ $n($u['erros'] ?? 0) }}</strong>@if ($u && $u['chamadas'])<small class="suave"> {{ number_format($u['pct_erros'], 1, ',', '.') }}%</small>@endif</div>
            <div><span>Tempo médio</span><strong>{{ $ms($u['media_ms'] ?? null) }}</strong></div>
            <div><span>Mais lenta</span><strong>{{ $ms($u['max_ms'] ?? null) }}</strong></div>
          </div>
          <dl class="api-dados">
            <div><dt>Endereço</dt><dd><code>{{ $a['rotas'] }}*</code> · {{ $contagemEndpoints[$chave] ?? 0 }} endpoint(s)</dd></div>
            <div><dt>Autenticação</dt><dd>{{ $a['autenticacao'] }}</dd></div>
            <div><dt>Quem usa</dt><dd>{{ $a['consumidor'] }} — {{ $consumidores[$chave] ?? '' }}</dd></div>
            <div><dt>Última atividade</dt><dd>@if ($u && $u['ultima']) hora das @dataHora($u['ultima']) @else <span class="suave">sem chamadas no período</span> @endif</dd></div>
          </dl>
          <div class="acoes">
            <a class="botao pequeno secundario" href="{{ route('admin.apis', ['dias' => $dias, 'aba' => 'endpoints', 'api' => $chave]) }}">Endpoints</a>
            <a class="botao pequeno secundario" href="{{ route('admin.apis', ['dias' => $dias, 'aba' => 'erros', 'api' => $chave]) }}">Erros</a>
            @include('admin.apis._suspender', ['chave' => "api:{$chave}", 'ativo' => $s['ativo'], 'rotulo' => 'a API '.$a['nome']])
          </div>
        </article>
      @endforeach
      </div>

      <h2>Chamadas {{ $dias === 1 ? 'por hora' : 'por dia' }}</h2>
      <div class="grafico-colunas" role="img" aria-label="Chamadas e erros por {{ $dias === 1 ? 'hora' : 'dia' }}">
        @foreach ($grafico as $c)
          <div title="{{ $c['rotulo'] }}: {{ $c['chamadas'] }} chamada(s), {{ $c['erros'] }} com erro">
            @if ($c['erros'])<i class="recusa" style="height: {{ round($c['erros'] / $maxCol * 100, 1) }}%"></i>@endif
            @if ($c['chamadas'] - $c['erros'] > 0)<i style="height: {{ round(($c['chamadas'] - $c['erros']) / $maxCol * 100, 1) }}%"></i>@endif
          </div>
        @endforeach
      </div>
      <div class="grafico-eixo">@foreach ($grafico as $i => $c)<span>{{ $i % $passoRotulo === 0 ? $c['rotulo'] : '' }}</span>@endforeach</div>
      <div class="grafico-legenda"><span><i></i>Com sucesso</span><span><i class="recusa"></i>Com erro (4xx/5xx)</span></div>
    </div>

    {{-- Endpoints: lidos das rotas --}}
    <div class="abas-painel" role="tabpanel" data-painel="endpoints">
      <form method="get" class="filtros">
        <input type="hidden" name="dias" value="{{ $dias }}"><input type="hidden" name="aba" value="endpoints">
        <label>API
          <select name="api" onchange="this.form.submit()">
            <option value="">Todas</option>
            @foreach ($catalogo as $chave => $a)<option value="{{ $chave }}" @selected($api === $chave)>{{ $a['nome'] }}</option>@endforeach
          </select>
        </label>
        <label>Procurar <input type="search" data-filtro-tabela="#api-endpoints" placeholder="endereço, nome, permissão"></label>
      </form>
      <div class="rolagem" tabindex="0" role="region" aria-label="Endpoints">
      <table class="tabela" id="api-endpoints">
        <thead><tr><th>API</th><th>Método</th><th>Endereço</th><th>Acesso</th><th>Limite</th><th class="num">Chamadas</th><th class="num">Erros</th><th class="num">Média</th><th class="num">Máx.</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        @foreach ($endpoints->when($api, fn ($c) => $c->where('api', $api)) as $e)
          @php
            $u = collect(explode(', ', $e['metodos']))->map(fn ($m) => $porRota[$e['rota'].'|'.$m] ?? null)->filter();
            $cham = $u->sum('chamadas'); $err = $u->sum('erros');
            $media = $cham ? (int) round($u->sum(fn ($x) => $x['media_ms'] * $x['chamadas']) / $cham) : null;
            $s = $sit('rota:'.$e['rota']); $apiAtiva = $sit('api:'.$e['api'])['ativo'];
          @endphp
          <tr data-filtro-texto="{{ strtolower($e['caminho'].' '.$e['rota'].' '.implode(' ', $e['permissoes']).' '.implode(' ', $e['perfis'])) }}">
            <td>{{ $catalogo[$e['api']]['nome'] }}</td>
            <td><code>{{ $e['metodos'] }}</code></td>
            <td class="quebra"><code>{{ $e['caminho'] }}</code><br><small class="suave">{{ $e['rota'] }}</small></td>
            <td class="quebra"><small>{{ $e['autenticacao'] }}@if ($e['perfis'])<br><span title="{{ implode(', ', $e['perfis']) }}">perfil: {{ $resumo($e['perfis']) }}</span>@endif @if ($e['permissoes'])<br><span title="{{ implode(', ', $e['permissoes']) }}">permissão: {{ $resumo($e['permissoes']) }}</span>@endif</small></td>
            <td><small>{{ implode(' · ', $e['limites']) ?: '—' }}</small></td>
            <td class="num">{{ $n($cham) }}</td>
            <td class="num @if ($err) erro @endif">{{ $n($err) }}</td>
            <td class="num">{{ $ms($media) }}</td>
            <td class="num">{{ $ms($u->max('max_ms')) }}</td>
            <td>
              @if (! $s['ativo'])<span class="etiqueta api-suspensa" title="{{ $s['motivo'] }}">Suspenso</span>
              @elseif (! $apiAtiva)<span class="etiqueta api-suspensa" title="A API inteira está suspensa">API suspensa</span>
              @else<span class="etiqueta situacao-online">Ativo</span>@endif
            </td>
            <td>@include('admin.apis._suspender', ['chave' => 'rota:'.$e['rota'], 'ativo' => $s['ativo'], 'rotulo' => 'o endpoint '.$e['caminho']])</td>
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
    </div>

    {{-- Erros: cada resposta 4xx/5xx --}}
    <div class="abas-painel" role="tabpanel" data-painel="erros">
      <form method="get" class="filtros">
        <input type="hidden" name="dias" value="{{ $dias }}"><input type="hidden" name="aba" value="erros">
        <label>API
          <select name="api">
            <option value="">Todas</option>
            @foreach ($catalogo as $chave => $a)<option value="{{ $chave }}" @selected($api === $chave)>{{ $a['nome'] }}</option>@endforeach
          </select>
        </label>
        <label>Tipo
          <select name="status">
            <option value="">Todos</option>
            <option value="4xx" @selected($status === '4xx')>4xx (pedido recusado: token, permissão, limite, dados)</option>
            <option value="5xx" @selected($status === '5xx')>5xx (falha no portal ou API suspensa)</option>
          </select>
        </label>
        <button class="botao" type="submit">Filtrar</button>
      </form>
      <p class="suave">Detalhe guardado por {{ (int) config('apis.dias_erros', 30) }} dias.</p>
      <div class="rolagem" tabindex="0" role="region" aria-label="Erros das APIs">
      <table class="tabela">
        <thead><tr><th>Data/hora</th><th>API</th><th>Status</th><th>Endereço</th><th>Mensagem</th><th>Usuário</th><th>IP</th><th class="num">Tempo</th></tr></thead>
        <tbody>
        @forelse ($erros as $er)
          <tr>
            <td>@dataHora($er->data_hora)</td>
            <td>{{ $catalogo[$er->api]['nome'] ?? $er->api }}</td>
            <td><span class="etiqueta {{ $er->status >= 500 ? 'api-suspensa' : 'alerta' }}">{{ $er->status }}</span></td>
            <td class="quebra"><code>{{ $er->metodo }} {{ $er->caminho }}</code></td>
            <td class="quebra"><small>{{ $er->mensagem ?? '—' }}</small></td>
            <td>{{ $er->usuario_id ? ($nomes[(int) $er->usuario_id] ?? '#'.$er->usuario_id) : '—' }}</td>
            <td>{{ $er->ip }}</td>
            <td class="num">{{ $ms($er->duracao_ms) }}</td>
          </tr>
        @empty
          <tr><td colspan="8" class="suave">Nenhum erro no período.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      {{ $erros->fragment('aba-erros')->links('partials.paginacao') }}
    </div>

    {{-- Histórico de suspensões --}}
    <div class="abas-painel" role="tabpanel" data-painel="historico">
      <div class="rolagem" tabindex="0" role="region" aria-label="Histórico de suspensões">
      <table class="tabela">
        <thead><tr><th>Data/hora</th><th>API / endpoint</th><th>Ação</th><th>Motivo</th><th>Por</th></tr></thead>
        <tbody>
        @forelse ($historico as $h)
          <tr>
            <td>@dataHora($h->data_hora)</td>
            <td>@if (str_starts_with($h->chave, 'api:')) API {{ $catalogo[substr($h->chave, 4)]['nome'] ?? substr($h->chave, 4) }} @else <code>{{ substr($h->chave, 5) }}</code> @endif</td>
            <td><span class="etiqueta {{ $h->ativo ? 'situacao-online' : 'api-suspensa' }}">{{ $h->ativo ? 'Reativou' : 'Suspendeu' }}</span></td>
            <td class="quebra">{{ $h->motivo ?? '—' }}</td>
            <td>{{ $h->por ?? '—' }}</td>
          </tr>
        @empty
          <tr><td colspan="5" class="suave">Nenhuma API foi suspensa até hoje.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </div>
</section>
@endsection
