@extends('layouts.portal')

@section('titulo', 'Solicitações de serviço')

@use('App\Models\Manutencao\SolicitacaoServico')
@use('App\Support\UnidadePadraoTela')

{{-- Painel das SS (04/12/2026), no mesmo padrão da lista de OS: compacta, sem rolagem lateral, linha clicável, títulos
     que ordenam, solicitante com foto e cartão, abas de unidade com a padrão gravada. --}}
@section('conteudo')
<section class="cartao lista-chamados">
  <p class="trilha">Ordens de serviço</p>
  <div class="titulo-com-acao">
    <h1>Solicitações de serviço (SS)</h1>
    @if (\App\Support\AcessoOs::podeSolicitar(auth()->user()))
      <a class="botao" href="{{ route('os.solicitacoes.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Nova solicitação de serviço</a>
    @endif
  </div>
  <p class="suave">Aprovada, a SS vira uma ordem de serviço (OS) com os mesmos dados; rejeitada, o motivo aparece para o solicitante.</p>

  @include('manutencao._abas-unidade', ['unidades' => $unidades, 'atual' => $unidade, 'padrao' => $unidadePadrao,
    'rota' => 'os.solicitacoes.index', 'rotaPadrao' => 'os.solicitacoes.padrao', 'manter' => array_filter(['status' => $status] + $filtros)])

  @php($manter = array_filter(['unidade' => $unidade, 'busca' => $busca, 'ordenar' => $ordenar, 'direcao' => $ordenar ? $direcao : null] + $filtros))
  @php($temFiltro = $busca !== '' || array_filter($filtros))
  <div class="os-totais-linha">
    <div class="os-totais">
      <a href="{{ route('os.solicitacoes.index', ['status' => ''] + $manter) }}" @class(['ativo' => $status === ''])>Todas <strong>{{ $totais->sum() }}</strong></a>
      @foreach (SolicitacaoServico::chipsLista() as $chave => $rotulo)
        <a href="{{ route('os.solicitacoes.index', ['status' => $chave] + $manter) }}" @class(['ativo' => $status === $chave]) title="{{ $rotulo }}">
          <span class="etiqueta os-ss-{{ $chave }} os-{{ $chave }}">{{ SolicitacaoServico::STATUS_CURTO[$chave] ?? $rotulo }}</span> <strong>{{ $totais[$chave] ?? 0 }}</strong></a>
      @endforeach
    </div>
    {{-- Período de abertura ao lado dos chips (14/12/2026); faz parte do formulário de filtros abaixo. --}}
    <div class="os-periodo">
      <label>Aberta de <input type="date" name="de" value="{{ $filtros['de'] }}" form="filtros-ss"></label>
      <label>até <input type="date" name="ate" value="{{ $filtros['ate'] }}" form="filtros-ss"></label>
    </div>
  </div>

  <form method="get" class="filtros filtros-chamados" id="filtros-ss">
    <input type="hidden" name="status" value="{{ $status }}">
    <input type="hidden" name="unidade" value="{{ $unidade }}">
    <input type="hidden" name="ordenar" value="{{ $ordenar }}">
    <input type="hidden" name="direcao" value="{{ $direcao }}">
    <label class="filtro-busca">Buscar <input type="search" name="busca" value="{{ $busca }}" placeholder="Nº da SS, título ou descrição"></label>
    {{-- Filtros (10/12/2026): funcionam junto com as abas, os chips e a busca; os contadores dos chips acompanham. --}}
    <label>Centro de custo
      <select name="cc" data-busca="Buscar centro de custo por código ou nome…">
        <option value="">Todos</option>
        @foreach ($centrosFiltro as $codigo => $rotuloCc)<option value="{{ $codigo }}" @selected($filtros['cc'] === $codigo)>{{ $rotuloCc }}</option>@endforeach
      </select></label>
    <label>Prioridade
      <select name="prioridade">
        <option value="">Todas</option>
        @foreach (SolicitacaoServico::PRIORIDADES as $v => $r)<option value="{{ $v }}" @selected($filtros['prioridade'] === $v)>{{ $r }}</option>@endforeach
      </select></label>
    <label>Área executante
      <select name="area" data-busca="Buscar área…">
        <option value="">Todas</option>
        @foreach ($areasFiltro as $a)<option value="{{ $a->id }}" @selected((int) $filtros['area'] === (int) $a->id)>{{ $a->nome }}</option>@endforeach
      </select></label>
    <label>Solicitante
      <select name="solicitante" data-busca="Buscar solicitante…">
        <option value="">Todos</option>
        @foreach ($solicitantesFiltro as $p)<option value="{{ $p->id }}" @selected((int) $filtros['solicitante'] === (int) $p->id)>{{ $p->nome }}</option>@endforeach
      </select></label>
    <div class="acoes">
      <button class="botao secundario" type="submit">Filtrar</button>
      @if ($temFiltro)<a class="botao secundario" href="{{ route('os.solicitacoes.index', ['unidade' => $unidade, 'status' => $status]) }}">Limpar</a>@endif
    </div>
  </form>

  @include('manutencao._legenda-unidades', ['atual' => $unidade])
  <table class="tabela tabela-chamados">
    <thead><tr>
      @foreach (['numero' => 'Nº', 'titulo' => 'Título', 'solicitante' => 'Solicitante', 'maquina' => 'Onde', 'area' => 'Área executante', 'emitida' => 'Aberta', 'prioridade' => 'Prioridade', 'situacao' => 'Situação'] as $campo => $rotulo)
        @include('partials.th-ordenar', ['campo' => $campo, 'rotulo' => $rotulo, 'ordenar' => $ordenar, 'direcao' => $direcao, 'classe' => 'col-'.$campo])
      @endforeach
    </tr></thead>
    <tbody>
    @forelse ($solicitacoes as $ss)
      <tr data-href="{{ route('os.solicitacoes.show', $ss) }}" @class(['chamado-alta' => in_array($ss->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true) && $ss->status === 'pendente',
        'linha-unidade-'.$ss->unidade => $unidade === UnidadePadraoTela::TODAS && count($unidades) > 1])>
        <td class="col-numero" data-rotulo="Nº"><a href="{{ route('os.solicitacoes.show', $ss) }}" class="chamado-numero">{{ $ss->numeroFormatado() }}</a></td>
        <td class="col-titulo" data-rotulo="Título">
          <strong class="chamado-titulo">{{ $ss->titulo ?: \Illuminate\Support\Str::limit($ss->descricao, 80) }}</strong>
          <span class="chamado-marcas">
            @if ($ss->maquina_parada && $ss->status === 'pendente')<span class="etiqueta os-rejeitada">Máquina parada</span>@endif
            @if ($ss->risco_integridade)<span class="etiqueta os-risco">Risco</span>@endif
            @if ($ss->automatica)<span class="etiqueta os-automatica">Automática</span>@endif
            @if ($ss->status === 'rejeitada' && $ss->motivo_rejeicao)<small class="erro">{{ \Illuminate\Support\Str::limit($ss->motivo_rejeicao, 70) }}</small>@endif
          </span>
        </td>
        <td class="col-solicitante" data-rotulo="Solicitante">@include('partials.pessoa-cartao', ['usuario' => $ss->solicitante, 'id' => 'ss-sol-'.$ss->id])</td>
        <td class="col-maquina" data-rotulo="Onde">@include('manutencao._recurso-nome', ['maquina' => $ss->maquina, 'ferramenta' => $ss->ferramentaMolde ?? $ss->ferramenta, 'itemTi' => $ss->itemTi, 'ativoManutencao' => $ss->ativoManutencao, 'local' => $ss->local])</td>
        <td class="col-area" data-rotulo="Área executante"><span class="chamado-area">{{ $ss->areaExecutante?->nome }}</span>
          @if ($unidade === UnidadePadraoTela::TODAS && count($unidades) > 1)<small class="suave">{{ config('oee.unidades')[$ss->unidade] ?? $ss->unidade }}</small>@endif</td>
        <td class="col-emitida" data-rotulo="Aberta"><span title="@dataHora($ss->criado_em)">{{ UnidadePadraoTela::ha($ss->criado_em) }}</span></td>
        <td class="col-prioridade" data-rotulo="Prioridade"><span class="etiqueta prioridade-{{ $ss->prioridade }}">{{ $ss->rotuloPrioridade() }}</span></td>
        @php($situacaoLista = $ss->statusLista())
        <td class="col-situacao" data-rotulo="Situação">
          @if ($situacaoLista === SolicitacaoServico::CONCLUIDA_OS)
            <span class="etiqueta os-ss-concluida_os" title="SS aprovada; a OS foi {{ mb_strtolower($ss->ordemServico->rotuloStatus()) }}">Concluída (OS)</span>
          @else
            <span class="etiqueta os-{{ $ss->status }}" title="{{ $ss->rotuloStatus() }}">{{ $ss->rotuloStatusCurto() }}</span>
          @endif
          {{-- SS aprovada: o número da OS gerada, que abre a OS (14/12/2026). --}}
          @if ($ss->ordemServico)<a class="chamado-os" href="{{ route('os.ordens.show', $ss->ordemServico) }}" title="Abrir a OS gerada por esta SS">{{ $ss->ordemServico->numeroFormatado() }}</a>@endif
        </td>
      </tr>
    @empty
      <tr><td colspan="8" class="suave">Nenhuma solicitação aqui.</td></tr>
    @endforelse
    </tbody>
  </table>
  {{ $solicitacoes->links('partials.paginacao') }}
</section>
@endsection
