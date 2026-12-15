@extends('layouts.portal')

@section('titulo', 'Preventivas (PAMP)')

@use('App\Services\Manutencao\SituacaoPreventiva')

@section('conteudo')
@php($meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'])
@php($mesesNome = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'])
@php($hoje = SituacaoPreventiva::hoje())
{{-- Parâmetros que os outros filtros mantêm: ano, unidade (abas do topo), situação (painel) e mês (tabela PAMP). --}}
@php($estado = array_filter(['ano' => $ano, 'unidade' => $unidadeAba, 'sit' => $situacao !== SituacaoPreventiva::FILTRO_PADRAO ? $situacao : null, 'mes' => $mes ?: null]))
@php($aceitas = SituacaoPreventiva::situacoesDoFiltro($situacao))
<section class="cartao">
  <p class="trilha">Ordens de serviço</p>
  <div class="titulo-com-acao">
    <h1>Preventivas — PAMP {{ $ano }}</h1>
    <div class="os-cabecalho">
      <a class="botao secundario" href="{{ route('os.preventivas.index', ['ano' => $ano - 1] + $estado) }}">@include('layouts.partials.icone', ['nome' => 'anterior']) {{ $ano - 1 }}</a>
      <a class="botao secundario" href="{{ route('os.preventivas.index', ['ano' => $ano + 1] + $estado) }}">{{ $ano + 1 }} @include('layouts.partials.icone', ['nome' => 'seta'])</a>
      <form method="post" action="{{ route('os.preventivas.gerar') }}" style="margin:0">@csrf<button class="botao secundario" type="submit">Gerar OS agora</button></form>
      <a class="botao" href="{{ route('os.preventivas.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Nova preventiva</a>
    </div>
  </div>
  {{-- Unidade (15/12/2026): as mesmas abas da lista de OS, com "Usar como padrão"; vale para o painel e as duas tabelas. --}}
  @if (count($unidades) > 1)
    <div class="prev-unidade">
      <span class="prev-unidade-rotulo">Unidade</span>
      @include('manutencao._abas-unidade', ['unidades' => $unidades, 'atual' => $unidadeAba, 'padrao' => $unidadePadrao,
        'rota' => 'os.preventivas.index', 'rotaPadrao' => 'os.preventivas.padrao', 'manter' => array_diff_key($estado, ['unidade' => 1])])
    </div>
  @endif
</section>

{{-- Painel (15/12/2026): cards, evolução de 6 meses e status; regra única App\Services\Manutencao\SituacaoPreventiva::painel. --}}
@php($cards = [
  ['chave' => 'em_aberto', 'classe' => 'prev-k-aberto', 'icone' => 'relogio', 'valor' => $painel['em_aberto'], 'rotulo' => 'Em aberto', 'sit' => ['aberta', 'programada'], 'link' => ['sit' => 'em_aberto']],
  ['chave' => 'atrasada', 'classe' => 'prev-k-atrasada', 'icone' => 'alerta', 'valor' => $painel['atrasada'], 'rotulo' => 'Atrasadas', 'sit' => ['atrasada'], 'link' => ['sit' => 'atrasada']],
  ['chave' => 'feita', 'classe' => 'prev-k-feita', 'icone' => 'check', 'valor' => $painel['feita_mes'], 'rotulo' => 'Concluídas em '.mb_strtolower($mesesNome[$painel['mes']->month - 1]), 'sit' => ['feita'], 'link' => ['sit' => 'feita']],
  ['chave' => 'vencendo', 'classe' => 'prev-k-vencendo', 'icone' => 'calendario', 'valor' => $painel['vencendo'], 'rotulo' => 'Vencem nos próximos '.SituacaoPreventiva::DIAS_VENCENDO.' dias', 'sit' => ['aberta', 'programada'],
    'link' => ['sit' => 'em_aberto', 'de' => $hoje->format('Y-m-d'), 'ate' => $painel['vencendo_ate']->format('Y-m-d')]],
])
<section class="cartao prev-painel" aria-labelledby="prev-painel-titulo">
  <div class="titulo-com-acao">
    <h2 id="prev-painel-titulo">Painel das preventivas</h2>
    <form method="get" class="prev-situacao" action="{{ route('os.preventivas.index') }}">
      @foreach (array_diff_key($estado, ['sit' => 1]) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
      <label>Situação
        <select name="sit" onchange="this.form.submit()">
          @foreach (SituacaoPreventiva::FILTROS_PAINEL as $v => $r)<option value="{{ $v }}" @selected($situacao === $v)>{{ $r }}</option>@endforeach
          @if (! array_key_exists($situacao, SituacaoPreventiva::FILTROS_PAINEL))<option value="{{ $situacao }}" selected>{{ SituacaoPreventiva::SITUACOES[$situacao] ?? $situacao }}</option>@endif
        </select></label>
      <noscript><button class="botao pequeno" type="submit">Filtrar</button></noscript>
    </form>
  </div>

  <div class="prev-kpis">
    @foreach ($cards as $c)
      <a @class(['prev-kpi', $c['classe'], 'prev-kpi-fora' => ! array_intersect($c['sit'], $aceitas)])
        href="{{ route('os.preventivas.index', $c['link'] + array_diff_key($estado, ['sit' => 1])) }}#os-preventiva">
        <span class="prev-kpi-icone">@include('layouts.partials.icone', ['nome' => $c['icone']])</span>
        <span><strong>{{ $c['valor'] }}</strong><span>{{ $c['rotulo'] }}</span></span>
      </a>
    @endforeach
  </div>

  <div class="prev-painel-grade">
    @include('manutencao.preventivas._evolucao', ['evolucao' => $painel['evolucao'], 'aceitas' => $aceitas, 'mesesNome' => $mesesNome])
    @if ($painel['atrasada'] > 0)
      <div class="prev-status prev-status-alerta" role="status">
        @include('layouts.partials.icone', ['nome' => 'alerta', 'classe' => 'prev-status-icone'])
        <strong>{{ $painel['atrasada'] }} {{ $painel['atrasada'] === 1 ? 'preventiva atrasada' : 'preventivas atrasadas' }}</strong>
        @if ($painel['atrasada_desde'])<small class="suave">A mais antiga venceu em {{ $painel['atrasada_desde']->format('d/m/Y') }}.</small>@endif
        <a class="botao pequeno secundario" href="{{ route('os.preventivas.index', ['sit' => 'atrasada'] + array_diff_key($estado, ['sit' => 1])) }}#os-preventiva">Ver as atrasadas</a>
      </div>
    @else
      <div class="prev-status prev-status-ok" role="status">
        @include('layouts.partials.icone', ['nome' => 'escudo', 'classe' => 'prev-status-icone'])
        <strong>Tudo em dia!</strong>
        <small class="suave">Nenhuma preventiva atrasada.</small>
      </div>
    @endif
  </div>
</section>

{{-- OS geradas pelas preventivas (regra das situações: App\Services\Manutencao\SituacaoPreventiva); unidade e situação
     vêm do topo e do painel. --}}
<section class="cartao" id="os-preventiva">
  <div class="titulo-com-acao">
    <h2>OS de preventiva</h2>
    <span class="suave">{{ $ordensPreventiva->total() }} {{ $ordensPreventiva->total() === 1 ? 'OS encontrada' : 'OS encontradas' }} · {{ SituacaoPreventiva::FILTROS_PAINEL[$situacao] ?? (SituacaoPreventiva::SITUACOES[$situacao] ?? '') }}</span>
  </div>
  <form method="get" class="filtros" action="{{ route('os.preventivas.index') }}#os-preventiva">
    @foreach ($estado as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
    <label>Prevista de <input type="date" name="de" value="{{ $filtroOs['de'] }}"></label>
    <label>até <input type="date" name="ate" value="{{ $filtroOs['ate'] }}"></label>
    <label>Área executante
      <select name="area" data-busca>
        <option value="">Todas</option>
        @foreach ($areasFiltro as $a)<option value="{{ $a->id }}" @selected((int) $filtroOs['area'] === (int) $a->id)>{{ $a->nome }}</option>@endforeach
      </select></label>
    <label>Centro de custo
      <select name="cc" data-busca="Buscar centro de custo por código ou nome…">
        <option value="">Todos</option>
        @foreach ($centrosFiltro as $codigo => $rotuloCc)<option value="{{ $codigo }}" @selected($filtroOs['cc'] === $codigo)>{{ $rotuloCc }}</option>@endforeach
      </select></label>
    <label>Responsável
      <select name="resp" data-busca>
        <option value="">Todos</option>
        @foreach ($mantenedoresFiltro as $m)<option value="{{ $m->id }}" @selected((int) $filtroOs['resp'] === (int) $m->id)>{{ $m->nomeExibicao() }}</option>@endforeach
      </select></label>
    <div class="acoes">
      <button class="botao pequeno" type="submit">Filtrar</button>
      <a class="botao pequeno secundario" href="{{ route('os.preventivas.index', $estado) }}#os-preventiva">Limpar</a>
    </div>
  </form>

  <div class="rolagem prev-lista-os" tabindex="0" role="region" aria-label="OS de preventiva">
  <table class="tabela">
    <thead><tr><th>OS</th><th>Preventiva</th><th>Máquina / centro de custo</th><th>Área / responsáveis</th><th>Prevista</th><th>Situação</th></tr></thead>
    <tbody>
    @forelse ($ordensPreventiva as $os)
      @php($sit = SituacaoPreventiva::de($os, $hoje))
      @php($nomes = $os->mantenedoresAtribuidos()->map(fn ($m) => $m->nomeExibicao()))
      <tr>
        <td><a href="{{ route('os.ordens.show', $os) }}"><strong>{{ $os->numeroFormatado() }}</strong></a></td>
        <td>@if ($os->plano)<strong>{{ $os->plano->codigo }}</strong> {{ $os->plano->descricao }}@else{{ $os->titulo }}@endif</td>
        <td>@if ($os->maquina)@include('manutencao._maquina', ['maquina' => $os->maquina])@else<span class="suave">CC</span> {{ $os->centro_custo ?: '—' }}@endif</td>
        <td>{{ $os->areaExecutante?->nome }}<br><small class="suave" title="{{ $nomes->join(', ') }}">{{ $nomes->count() <= 2 ? ($nomes->join(', ') ?: 'sem responsável') : $nomes->first().' +'.($nomes->count() - 1) }}</small></td>
        <td>{{ $os->prevista_para?->format('d/m/Y') ?? '—' }}</td>
        <td><span class="sit-prev sit-{{ $sit }}">{{ SituacaoPreventiva::SITUACOES[$sit] ?? 'Cancelada' }}</span></td>
      </tr>
    @empty
      <tr><td colspan="6" class="suave">Nenhuma OS de preventiva com esses filtros.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $ordensPreventiva->links() }}
</section>

{{-- Tabela PAMP (calendário do ano): unidade e situação do topo + filtro de mês. --}}
<section class="cartao" id="pamp">
  <div class="titulo-com-acao">
    <h2>PAMP {{ $ano }}</h2>
    <span class="suave">{{ $planos->count() }} {{ $planos->count() === 1 ? 'preventiva' : 'preventivas' }}</span>
  </div>
  <p class="suave">O sistema gera sozinho a OS de cada preventiva todo dia de madrugada, alguns dias antes da data (antecedência do plano).
    No calendário: <span class="marca programada" style="display:inline-block;padding:0 .3rem">P</span> programada,
    <span class="etiqueta os-aguardando_material">em aberto</span>, <span class="etiqueta os-rejeitada">atrasada</span>, <span class="etiqueta os-aprovada">feita</span>.
    @if ($situacao !== 'todas') Com a situação "{{ SituacaoPreventiva::FILTROS_PAINEL[$situacao] ?? (SituacaoPreventiva::SITUACOES[$situacao] ?? $situacao) }}", só as preventivas com alguma OS de {{ $ano }} nessa situação{{ in_array('programada', $aceitas, true) ? ' ou com programação ainda sem OS' : '' }}.@endif</p>

  <form method="get" class="filtros" action="{{ route('os.preventivas.index') }}#pamp">
    @foreach (array_diff_key($estado, ['mes' => 1]) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
    <label>Mês
      <select name="mes" onchange="this.form.submit()">
        <option value="">Todos</option>
        @foreach ($mesesNome as $i => $nome)<option value="{{ $i + 1 }}" @selected($mes === $i + 1)>{{ $nome }}</option>@endforeach
      </select></label>
    <noscript><button class="botao pequeno" type="submit">Filtrar</button></noscript>
    @if ($mes)<small class="suave">Preventivas com programação ou OS em {{ mb_strtolower($mesesNome[$mes - 1]) }} de {{ $ano }}.</small>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Calendário das preventivas">
  <table class="tabela pamp">
    <thead><tr><th>Preventiva</th><th>Máquina</th><th>Área / responsável</th><th>Periodicidade</th><th>Próxima</th>
      @foreach ($meses as $i => $m)<th @class(['mes', 'mes-destaque' => $mes === $i + 1])>{{ $m }}</th>@endforeach<th></th></tr></thead>
    <tbody>
    @forelse ($planos as $p)
      <tr @class(['suave' => ! $p->ativo])>
        <td><strong>{{ $p->codigo }}</strong> {{ $p->descricao }}<br><small class="suave">{{ $p->itens_count }} itens no checklist{{ $p->ativo ? '' : ' · inativa' }}</small></td>
        <td>@include('manutencao._maquina', ['maquina' => $p->maquina])</td>
        <td>{{ $p->areaExecutante?->nome }}<br><small class="suave" title="{{ $p->listaResponsaveis()->map(fn ($m) => $m->nomeExibicao())->join(', ') }}">{{ $p->resumoResponsaveis() ?: '—' }}</small></td>
        <td>{{ $p->rotuloPeriodicidade() }}</td>
        <td>{{ $p->proxima_em?->format('d/m/Y') ?? '—' }}</td>
        @for ($m = 1; $m <= 12; $m++)
          <td @class(['mes', 'mes-destaque' => $mes === $m])>
            @foreach ($calendario[$p->id][$m] ?? [] as $os)
              @php($sit = SituacaoPreventiva::de($os, $hoje))
              <a class="marca {{ $sit === 'cancelada' ? 'programada' : $sit }}" href="{{ route('os.ordens.show', $os) }}" title="{{ $os->numeroFormatado() }} — {{ $os->prevista_para->format('d/m') }} — {{ $os->rotuloStatus() }}">{{ $os->prevista_para->format('d') }}</a>
            @endforeach
            @if (empty($calendario[$p->id][$m]) && $p->ativo && $p->periodicidade === 'meses' && $p->temNoMes($m))<span class="marca programada">P</span>@endif
          </td>
        @endfor
        <td class="acoes-linha">
          <a class="botao pequeno secundario" href="{{ route('os.preventivas.edit', $p) }}">Editar</a>
          <form method="post" action="{{ route('os.preventivas.destroy', $p) }}" style="display:inline-block;margin:.25rem 0 0"
            onsubmit="return confirm('Excluir a preventiva {{ $p->codigo }}? Ela some da lista e não gera mais OS. As OS já geradas continuam como estão.')">
            @csrf @method('delete')
            <button class="botao pequeno perigo" type="submit">Excluir</button>
          </form>
        </td>
      </tr>
    @empty
      <tr><td colspan="18" class="suave">{{ $mes ? 'Nenhuma preventiva com programação ou OS em '.mb_strtolower($mesesNome[$mes - 1]).' de '.$ano.'.' : ($situacao !== 'todas' ? 'Nenhuma preventiva com OS de '.$ano.' nessa situação.' : 'Nenhuma preventiva cadastrada.') }}</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</section>
@endsection
