@extends('layouts.portal')

@section('titulo', 'Apontamento real')

@use('App\Support\Formato')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Produção</p>
  <div class="titulo-com-acao">
    <h1>Apontamento real</h1>
    <div class="acoes">
      @if (auth()->user()->pode('timeline'))
        <a class="botao secundario" href="{{ route('timeline') }}">@include('layouts.partials.icone', ['nome' => 'timeline']) Ver timeline</a>
      @endif
      <a class="botao" href="{{ route('apontamentos.create', array_filter(['maquina_id' => $filtroMaquina])) }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo apontamento</a>
    </div>
  </div>
  <p class="suave">Cada apontamento diz em que estado (legenda) a máquina ficou, do horário inicial ao final. Sem horário final, a máquina continua nesse estado; ao registrar o próximo, o anterior é encerrado sozinho.</p>

  {{-- Filtros (04/12/2026): máquina com busca, dia (rápidos ou uma data), OP e legenda. --}}
  <form method="get" class="filtros filtros-apontamentos" novalidate>
    <input type="hidden" name="ordenar" value="{{ $ordenar }}">
    <input type="hidden" name="direcao" value="{{ $direcao }}">
    <label>Máquina
      <select name="maquina_id" data-busca="Buscar máquina pelo nome ou código…">
        <option value="">Todas</option>
        @foreach ($maquinas as $m)
          <option value="{{ $m->id }}" @selected($filtroMaquina === $m->id)>{{ $m->nome }} ({{ $m->codigo }})</option>
        @endforeach
      </select>
    </label>
    <label>Dia
      <select name="periodo" data-periodo-apontamentos>
        <option value="">Todos</option>
        @foreach (\App\Http\Controllers\ApontamentoEstadoController::PERIODOS as $chave => [$rotulo])
          <option value="{{ $chave }}" @selected($filtroPeriodo === (string) $chave)>{{ $rotulo }}</option>
        @endforeach
      </select>
    </label>
    <label data-campo-data @if ($filtroPeriodo !== 'data') hidden @endif>Data
      <input type="date" name="data" value="{{ $filtroData ?? now(config('oee.fuso_exibicao'))->format('Y-m-d') }}" @disabled($filtroPeriodo !== 'data')>
    </label>
    @include('partials.campo-op', ['op' => $filtroOp, 'nome' => 'op', 'rotulo' => 'OP', 'vazio' => 'Todas', 'compacto' => false])
    <label>Legenda
      <select name="legenda_id" data-busca="Buscar legenda…">
        <option value="">Todas</option>
        @foreach ($legendas as $l)
          <option value="{{ $l->id }}" @selected($filtroLegenda === $l->id)>{{ $l->codigo }} — {{ $l->descricao }}</option>
        @endforeach
      </select>
    </label>
    <div class="acoes" style="align-self:end">
      <button class="botao secundario" type="submit">Filtrar</button>
      @if ($filtroMaquina || $filtroPeriodo || $filtroOpNumero !== '' || $filtroLegenda)
        <a class="botao secundario" href="{{ route('apontamentos.index') }}">Limpar</a>
      @endif
    </div>
  </form>
  @if ($filtroOpNumero !== '' && ! $filtroOp)<p class="aviso alerta">OP {{ $filtroOpNumero }} não encontrada.</p>@endif
  <script>
    // "Escolher a data…" mostra o campo de data; os outros períodos escondem (e não enviam) a data.
    (function () {
      var periodo = document.querySelector('[data-periodo-apontamentos]');
      var campo = document.querySelector('[data-campo-data]');
      if (!periodo || !campo) return;
      periodo.addEventListener('change', function () {
        var escolher = periodo.value === 'data';
        campo.hidden = !escolher;
        campo.querySelector('input').disabled = !escolher;
        if (escolher) campo.querySelector('input').focus();
      });
    })();
  </script>

  <div class="rolagem" tabindex="0" role="region" aria-label="Apontamentos">
  <table class="tabela">
    <thead><tr>
      @foreach (['maquina' => 'Máquina', 'legenda' => 'Legenda', 'inicio' => 'Início', 'fim' => 'Fim'] as $campo => $rotulo)
        @include('partials.th-ordenar', compact('campo', 'rotulo', 'ordenar', 'direcao'))
      @endforeach
      @include('partials.th-ordenar', ['campo' => 'duracao', 'rotulo' => 'Duração', 'classe' => 'num', 'ordenar' => $ordenar, 'direcao' => $direcao])
      <th>Operador</th>
      @foreach (['op' => 'Ordem de produção', 'referencia' => 'Referência', 'registrado' => 'Registrado por', 'alterado' => 'Alterado'] as $campo => $rotulo)
        @include('partials.th-ordenar', compact('campo', 'rotulo', 'ordenar', 'direcao'))
      @endforeach
      <th></th>
    </tr></thead>
    <tbody>
    @forelse ($apontamentos as $a)
      <tr>
        <td>{{ $a->maquina?->nome }}</td>
        <td><span class="tl-chip"><i class="tl-cor" style="background: {{ $a->legenda?->cor }}"></i>{{ $a->legenda?->codigo }} <small class="suave">{{ $a->legenda?->descricao }}</small></span></td>
        <td>@dataHora($a->inicio)</td>
        <td>{!! $a->fim ? e(\App\Providers\AppServiceProvider::dataHora($a->fim)) : '<span class="etiqueta situacao-online">em andamento</span>' !!}</td>
        <td class="num">{{ Formato::minutos($a->duracaoMin()) }}</td>
        <td>{{ $a->operadorResponsavel?->nome ?? '-' }}</td>
        <td>@if ($a->ordemProducao)<code>{{ $a->ordemProducao->numero }}</code> <span class="etiqueta op-{{ $a->ordemProducao->status }}">{{ $a->ordemProducao->rotuloStatus() }}</span>@else - @endif</td>
        <td>{{ $a->referencia ?? '-' }}</td>
        <td>{{ $a->criadoPor?->nome ?? '-' }}@if ($a->automaticoIot()) <span class="etiqueta selo-iot" title="{{ $a->textoOrigem() }}">IoT</span>@endif</td>
        <td>@if ($a->atualizado_por_id){{ $a->atualizadoPor?->nome ?? '-' }}<br><small class="suave">{{ $a->atualizado_em?->copy()->setTimezone(config('oee.fuso_exibicao'))->format('d/m H:i') }}</small>@else<span class="suave">-</span>@endif</td>
        <td><a class="botao pequeno secundario" href="{{ route('apontamentos.edit', $a) }}">Editar</a>
          @if (in_array($a->legenda?->tipo, ['parada', 'planejada'], true) && (auth()->user()->pode('os_solicitar') || auth()->user()->pode('os_aprovar')))
            <a class="botao pequeno secundario" href="{{ route('os.solicitacoes.create', ['apontamento' => $a->id]) }}" title="Abrir solicitação de serviço para esta parada">Abrir SS</a>
          @endif</td>
      </tr>
    @empty
      <tr><td colspan="11" class="suave">Nenhum apontamento encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $apontamentos->links('partials.paginacao') }}
</section>
@endsection
