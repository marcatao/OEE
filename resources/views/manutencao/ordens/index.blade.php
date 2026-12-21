@extends('layouts.portal')

@section('titulo', 'Ordens de serviço')

@use('App\Models\Manutencao\OrdemServico')
@use('App\Models\Manutencao\SolicitacaoServico')
@use('App\Support\UnidadePadraoTela')

{{-- Painel das OS (04/12/2026): lista compacta sem rolagem lateral, linha inteira clicável (abre a OS), títulos que
     ordenam, solicitante com foto e cartão, abas de unidade com a padrão gravada. --}}
@section('conteudo')
<section class="cartao lista-chamados">
  <p class="trilha">Ordens de serviço</p>
  <div class="titulo-com-acao">
    <h1>Ordens de serviço (OS)</h1>
    @if (\App\Support\AcessoOs::podeSolicitar(auth()->user()))
      <a class="botao" href="{{ route('os.solicitacoes.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Nova solicitação de serviço</a>
    @endif
  </div>

  @include('manutencao._abas-unidade', ['unidades' => $unidades, 'atual' => $f['unidade'], 'padrao' => $unidadePadrao,
    'rota' => 'os.ordens.index', 'rotaPadrao' => 'os.ordens.padrao', 'manter' => ['status' => $f['status']]])

  <div class="os-totais">
    <a href="{{ route('os.ordens.index', ['status' => 'em_aberto'] + $f) }}" @class(['ativo' => $f['status'] === 'em_aberto'])>Em aberto
      <strong>{{ collect(\App\Http\Controllers\Manutencao\OrdemServicoController::EM_ABERTO)->sum(fn ($s) => $totais[$s] ?? 0) }}</strong></a>
    @foreach (OrdemServico::STATUS as $chave => $rotulo)
      <a href="{{ route('os.ordens.index', ['status' => $chave] + $f) }}" @class(['ativo' => $f['status'] === $chave]) title="{{ $rotulo }}">
        <span class="etiqueta os-{{ $chave }}">{{ OrdemServico::STATUS_CURTO[$chave] ?? $rotulo }}</span> <strong>{{ $totais[$chave] ?? 0 }}</strong></a>
    @endforeach
    <a href="{{ route('os.ordens.index', ['status' => ''] + $f) }}" @class(['ativo' => $f['status'] === ''])>Todas</a>
  </div>

  @if ($itemFiltro)
    <p class="aviso info">Só as OS do item de TI <a href="{{ route('inventario-ti.show', $itemFiltro) }}"><strong>{{ $itemFiltro->codigo() }}</strong> — {{ $itemFiltro->descricao }}</a>.
      <a href="{{ route('os.ordens.index', array_filter(['status' => $f['status'], 'unidade' => $f['unidade']])) }}">Ver todas as OS</a></p>
  @endif
  <form method="get" class="filtros filtros-chamados">
    <input type="hidden" name="status" value="{{ $f['status'] }}">
    <input type="hidden" name="unidade" value="{{ $f['unidade'] }}">
    <input type="hidden" name="ordenar" value="{{ $ordenar }}">
    <input type="hidden" name="direcao" value="{{ $direcao }}">
    @if ($itemFiltro)<input type="hidden" name="item_ti" value="{{ $itemFiltro->id }}">@endif
    <label class="filtro-busca">Buscar <input type="search" name="busca" value="{{ $f['busca'] }}" placeholder="Nº da OS/SS, título ou descrição"></label>
    <label>Máquina
      <select name="maquina" data-busca="Buscar máquina…"><option value="">Todas</option>
        @foreach ($maquinas as $m)<option value="{{ $m->id }}" @selected($f['maquina'] === $m->id)>{{ $m->nome }} ({{ $m->codigo }})</option>@endforeach
      </select></label>
    <label>Mantenedor
      <select name="responsavel" data-busca="Buscar mantenedor…"><option value="">Todos</option>
        @foreach ($mantenedores as $m)<option value="{{ $m->id }}" @selected($f['responsavel'] === $m->id)>{{ $m->nome }}</option>@endforeach
      </select></label>
    <label>Tipo
      <select name="tipo"><option value="">Todos</option>
        @foreach (SolicitacaoServico::TIPOS_TODOS as $v => $r)<option value="{{ $v }}" @selected($f['tipo'] === $v)>{{ $r }}</option>@endforeach
      </select></label>
    @if ($ferramentaria)
      {{-- Centro de custo (21/12/2026): só na aba Ferramentaria, com busca por código ou nome. --}}
      <label>Centro de custo
        <select name="cc" data-busca="Buscar centro de custo por código ou nome…"><option value="">Todos</option>
          @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected($f['cc'] === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
        </select></label>
    @endif
    <label>Emitida de <input type="date" name="de" value="{{ $f['de'] }}"></label>
    <label>até <input type="date" name="ate" value="{{ $f['ate'] }}"></label>
    <div class="acoes">
      <button class="botao secundario" type="submit">Filtrar</button>
      @if ($f['busca'] !== '' || $f['maquina'] || $f['responsavel'] || $f['tipo'] !== '' || $f['de'] !== '' || $f['ate'] !== '' || $f['cc'] !== '')
        <a class="botao secundario" href="{{ route('os.ordens.index', ['unidade' => $f['unidade'], 'status' => $f['status']]) }}">Limpar</a>
      @endif
    </div>
  </form>

  @include('manutencao._legenda-unidades', ['atual' => $f['unidade']])
  <table @class(['tabela', 'tabela-chamados', 'com-status-os' => $ferramentaria])>
    <thead><tr>
      @foreach (['numero' => 'Nº', 'titulo' => 'Título', 'solicitante' => 'Solicitante', 'maquina' => 'Onde', 'area' => 'Área / mantenedores', 'emitida' => 'Emitida', 'prioridade' => 'Prioridade', 'situacao' => 'Situação'] as $campo => $rotulo)
        @include('partials.th-ordenar', ['campo' => $campo, 'rotulo' => $rotulo, 'ordenar' => $ordenar, 'direcao' => $direcao, 'classe' => 'col-'.$campo])
      @endforeach
      @if ($ferramentaria)<th class="col-status-os">Status</th>@endif
    </tr></thead>
    <tbody>
    @forelse ($ordens as $os)
      @php
        $aberta = in_array($os->status, OrdemServico::STATUS_ABERTOS, true);
        $mantenedoresOs = $os->mantenedoresAtribuidos();
      @endphp
      <tr data-href="{{ route('os.ordens.show', $os) }}" @class(['chamado-alta' => in_array($os->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true) && $aberta,
        'linha-unidade-'.$os->unidade => $f['unidade'] === UnidadePadraoTela::TODAS && count($unidades) > 1])>
        <td class="col-numero" data-rotulo="Nº"><a href="{{ route('os.ordens.show', $os) }}" class="chamado-numero">{{ $os->numeroFormatado() }}</a>
          @if ($os->solicitacao_id)<small class="suave">SS {{ str_pad((string) $os->solicitacao_id, 6, '0', STR_PAD_LEFT) }}</small>@elseif ($os->plano_preventiva_id)<small class="suave">Preventiva</small>@endif</td>
        <td class="col-titulo" data-rotulo="Título">
          <strong class="chamado-titulo">{{ $os->titulo ?: \Illuminate\Support\Str::limit($os->descricao, 80) }}</strong>
          <span class="chamado-marcas">
            @if ($os->maquina_parada && $aberta)<span class="etiqueta os-rejeitada">Máquina parada</span>@endif
            @if ($os->risco_integridade)<span class="etiqueta os-risco">Risco</span>@endif
            @if ($os->automatica)<span class="etiqueta os-automatica">Automática</span>@endif
            @if ($os->prevista_para)<small class="suave">prevista {{ $os->prevista_para->format('d/m') }}</small>@endif
          </span>
        </td>
        <td class="col-solicitante" data-rotulo="Solicitante">
          @if ($os->solicitante)@include('partials.pessoa-cartao', ['usuario' => $os->solicitante, 'id' => 'os-sol-'.$os->id])
          @else<span class="suave">{{ $os->plano_preventiva_id ? 'PAMP (preventiva)' : '—' }}</span>@endif
        </td>
        <td class="col-maquina" data-rotulo="Onde">@include('manutencao._recurso-nome', ['maquina' => $os->maquina, 'ferramenta' => $os->ferramentaMolde ?? $os->ferramenta, 'itemTi' => $os->itemTi, 'ativoManutencao' => $os->ativoManutencao, 'local' => $os->local])</td>
        <td class="col-area" data-rotulo="Área / mantenedores"><span class="chamado-area">{{ $os->areaExecutante?->nome }}</span>
          <span class="chamado-pessoas">
            @forelse ($mantenedoresOs as $mt)
              @if ($mt->usuario)@include('partials.pessoa-cartao', ['usuario' => $mt->usuario, 'id' => 'os-mt-'.$os->id.'-'.$mt->id, 'mini' => true])
              @else<small>{{ $mt->nomeExibicao() }}</small>@endif
            @empty<small class="suave">definir depois</small>@endforelse
          </span></td>
        <td class="col-emitida" data-rotulo="Emitida"><span title="@dataHora($os->criado_em)">{{ UnidadePadraoTela::ha($os->criado_em) }}</span></td>
        <td class="col-prioridade" data-rotulo="Prioridade"><span class="etiqueta prioridade-{{ $os->prioridade }}">{{ $os->rotuloPrioridade() }}</span></td>
        <td class="col-situacao" data-rotulo="Situação"><span class="etiqueta os-{{ $os->status }}" title="{{ $os->rotuloStatus() }}">{{ $os->rotuloStatusCurto() }}</span></td>
        @if ($ferramentaria)
          @php($pctOs = $andamento[(int) $os->id] ?? null)
          <td class="col-status-os" data-rotulo="Status">
            @if ($pctOs === null)<span class="suave">—</span>
            @else<span class="os-andamento" title="Média do andamento dos componentes"><span class="os-andamento-barra" role="progressbar" aria-valuenow="{{ $pctOs }}" aria-valuemin="0" aria-valuemax="100" aria-label="Status da OS"><b style="width:{{ $pctOs }}%"></b></span> <strong>{{ $pctOs }}%</strong></span>@endif
          </td>
        @endif
      </tr>
    @empty
      <tr><td colspan="{{ $ferramentaria ? 9 : 8 }}" class="suave">Nenhuma OS encontrada.</td></tr>
    @endforelse
    </tbody>
  </table>
  {{ $ordens->links('partials.paginacao') }}
</section>
@endsection
