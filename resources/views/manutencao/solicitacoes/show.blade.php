@extends('layouts.portal')

@section('titulo', $ss->numeroFormatado())

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › <a href="{{ route('os.solicitacoes.index') }}">Solicitações</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $ss->numeroFormatado() }}@if ($ss->titulo) — {{ $ss->titulo }}@endif</h1>
    <div class="os-cabecalho">
      <span class="etiqueta os-{{ $ss->status }}">{{ $ss->rotuloStatus() }}</span>
      @if ($ss->ordemServico)<a class="botao" href="{{ route('os.ordens.show', $ss->ordemServico) }}">Abrir {{ $ss->ordemServico->numeroFormatado() }}</a>@endif
      @if (! $revisar && (int) $ss->solicitante_id === (int) auth()->id() && $ss->status === 'pendente')
        <a class="botao secundario" href="{{ route('os.solicitacoes.edit', $ss) }}">Editar</a>
      @endif
    </div>
  </div>
  @include('manutencao._erros')

  @if ($ss->status === 'rejeitada')
    <p class="aviso erro"><strong>Rejeitada</strong> por {{ $ss->analisadoPor?->nome }} em @dataHora($ss->analisado_em): {{ $ss->motivo_rejeicao }}</p>
  @elseif ($ss->status === 'aprovada')
    <p class="aviso ok">Aprovada por {{ $ss->analisadoPor?->nome }} em @dataHora($ss->analisado_em).</p>
  @endif

  @if ($revisar)
    {{-- Aprovador: revisa e altera o que precisar direto aqui, escolhe os mantenedores e aprova. --}}
    <dl class="dados-curtos">
      <div><dt>Solicitante</dt><dd>{{ $ss->solicitante?->nome }}<br><small class="suave">{{ $ss->centro_custo_solicitante }}</small></dd></div>
      <div><dt>Aberta em</dt><dd>@dataHora($ss->criado_em)</dd></div>
    </dl>
    <form method="post" action="{{ route('os.solicitacoes.aprovar', $ss) }}" class="formulario-vertical ss-form ss-revisao" @if ($ferr) enctype="multipart/form-data" @endif>
      @csrf
      @if ($ferr)
        {{-- Ferramentaria (17/12/2026): aprovação em 2 níveis. --}}
        <p class="aviso">@if ($ss->aguardaFerramentaria())<strong>2ª aprovação — Gestor da Ferramentaria.</strong> Revise os dados e o prazo e marque as etapas de cada componente: ao aprovar, a SS vira OS.
          @else<strong>1ª aprovação — Gestor de Projetos.</strong> Revise os dados e o prazo e inclua os componentes: ao aprovar, a SS vai para a aprovação da Ferramentaria.@endif</p>
        @if ($ss->aprovadoProjetosPor)<p class="suave">1ª aprovação por {{ $ss->aprovadoProjetosPor->nome }} em @dataHora($ss->aprovado_projetos_em).</p>@endif
      @else
      <p class="aviso">Revise a solicitação: você pode alterar qualquer campo antes de aprovar. Depois de aprovada, a OS não muda mais.</p>
      @endif
      @include('manutencao.solicitacoes._campos', $campos)
      @if ($ferr && ! $ss->aguardaFerramentaria())
        @include('ferramentaria._aprovacao-componentes')
      @elseif ($ferr)
        <fieldset class="ss-etapa"><legend><span class="ss-passo">C</span> Componentes (1ª aprovação)</legend>@include('ferramentaria._componentes-ss', ['itens' => $ferr['itens']])</fieldset>
        @include('ferramentaria._aprovacao-etapas')
      @endif
      @if (! $ferr || $ss->aguardaFerramentaria())
      @include('manutencao._escolher-mantenedores', ['area' => $ss->areaExecutante?->nome, 'mantenedores' => $mantenedores, 'marcados' => [], 'fixo' => $ferr ? null : $meuMantenedor])
      @endif
      <div class="acoes">
        <button class="botao" type="submit" name="acao" value="aprovar">@include('layouts.partials.icone', ['nome' => 'check']) {{ $ferr ? ($ss->aguardaFerramentaria() ? 'Aprovar e gerar a OS' : 'Aprovar (1ª aprovação)') : 'Aprovar e emitir OS' }}</button>
        <button class="botao secundario" type="submit" name="acao" value="salvar" @if ($ferr) formnovalidate @endif>Só salvar as alterações</button>
      </div>
    </form>
    <div class="ss-analise">
      <form method="post" action="{{ route('os.solicitacoes.rejeitar', $ss) }}" class="ss-analise-bloco ss-rejeitar">
        @csrf
        <label>Motivo da rejeição <input name="motivo_rejeicao" maxlength="500" required placeholder="O motivo vai para o solicitante"></label>
        <button class="botao secundario" type="submit">Rejeitar</button>
      </form>
      @if ($podeCancelar)
        <form method="post" action="{{ route('os.solicitacoes.cancelar', $ss) }}" class="ss-analise-bloco" onsubmit="return confirm('Cancelar esta solicitação?')">
          @csrf
          <button class="botao secundario" type="submit">Cancelar solicitação</button>
        </form>
      @endif
    </div>
  @else
    <dl class="dados-curtos">
      <div><dt>Solicitante</dt><dd>{{ $ss->solicitante?->nome }}<br><small class="suave">{{ $ss->centro_custo_solicitante }}</small></dd></div>
      <div><dt>Aberta em</dt><dd>@dataHora($ss->criado_em)</dd></div>
      <div><dt>Tipo</dt><dd>{{ $ss->rotuloTipo() }}</dd></div>
      <div><dt>Prioridade</dt><dd class="prioridade-{{ $ss->prioridade }}">{{ $ss->rotuloPrioridade() }}</dd></div>
      <div><dt>{{ ($ss->ferramenta_id || $ss->ferramenta_molde_id) ? 'Ferramenta/molde' : ($ss->item_ti_id ? 'Item de TI' : ($ss->ativo_manutencao_id ? 'Ativo' : 'Máquina')) }}</dt><dd>@include('manutencao._maquina', ['maquina' => $ss->maquina, 'ferramenta' => $ss->ferramentaMolde ?? $ss->ferramenta, 'itemTi' => $ss->itemTi, 'ativoManutencao' => $ss->ativoManutencao])@if ($ss->maquina_parada)<br><span class="os-parada">máquina parada</span>@endif
        @if ($ss->risco_integridade)<br><span class="os-parada">oferece risco à integridade</span>@endif</dd></div>
      @if ($ss->local)
        <div><dt>Local</dt><dd>@include('manutencao._local', ['local' => $ss->local])</dd></div>
      @endif
      @if ($ss->componente)
        <div><dt>Componente</dt><dd><code>{{ $ss->componente->codigo }}</code> {{ $ss->componente->descricao }} <small class="suave">{{ \App\Support\AcessoOs::ondeEstaComponente($ss->componente) }}</small></dd></div>
      @endif
      <div><dt>Área executante</dt><dd>{{ $ss->areaExecutante?->nome }} <span class="etiqueta unidade-{{ $ss->unidade }}">{{ config('oee.unidades')[$ss->unidade] ?? $ss->unidade }}</span></dd></div>
      <div><dt>Centro de custo</dt><dd>{{ $ss->centro_custo ?: '—' }}</dd></div>
      @if ($ss->prazo_entrega)<div><dt>Prazo de entrega</dt><dd>{{ $ss->prazo_entrega->format('d/m/Y') }}</dd></div>@endif
      @if ($ss->aprovadoProjetosPor)<div><dt>1ª aprovação (Projetos)</dt><dd>{{ $ss->aprovadoProjetosPor->nome }}<br><small class="suave">@dataHora($ss->aprovado_projetos_em)</small></dd></div>@endif
    </dl>
    @if ($ferr && $ferr['itens']->isNotEmpty())
      <h2>Componentes</h2>
      @include('ferramentaria._componentes-ss', ['itens' => $ferr['itens']])
    @endif
    <h2>Descrição</h2>
    <p class="os-texto">{{ $ss->descricao }}</p>
    @if ($ss->anexos->isNotEmpty())
      <h2>Fotos e vídeos</h2>
      <style>
        .ss-anexos { display:flex; flex-wrap:wrap; gap:.6rem; margin-bottom:1rem; }
        .ss-anexo { display:flex; flex-direction:column; align-items:center; gap:.2rem; width:7.5rem; text-decoration:none; color:var(--texto); }
        .ss-anexo img, .ss-anexo-video { width:7.5rem; height:7.5rem; object-fit:cover; border-radius:8px; border:1px solid var(--borda-forte); background:var(--fundo); }
        .ss-anexo-video { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:.3rem; font-weight:600; }
        .ss-anexo small { color:var(--suave); }
      </style>
      <div class="ss-anexos">
        @foreach ($ss->anexos as $a)
          <a class="ss-anexo" href="{{ route('os.solicitacoes.anexo', $a->id) }}" target="_blank" rel="noopener" title="{{ $a->nome }} · {{ $a->tamanhoLegivel() }}">
            @if ($a->ehImagem())<img src="{{ route('os.solicitacoes.anexo', $a->id) }}" alt="{{ $a->nome }}" loading="lazy">
            @else<span class="ss-anexo-video">@include('layouts.partials.icone', ['nome' => 'camera']) Vídeo</span>@endif
            <small>{{ $a->tamanhoLegivel() }}</small>
          </a>
        @endforeach
      </div>
    @endif

    @if ($ss->status === 'pendente' && ($podeAprovar || $podeCancelar))
      <div class="ss-analise">
        @if ($podeAprovar)
          <h2>Análise da solicitação</h2>
          <form method="post" action="{{ route('os.solicitacoes.aprovar', $ss) }}" class="ss-analise-bloco">
            @csrf
            @include('manutencao._escolher-mantenedores', ['area' => $ss->areaExecutante?->nome, 'mantenedores' => $mantenedores, 'marcados' => [], 'fixo' => $meuMantenedor])
            <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Aprovar e emitir OS</button></div>
          </form>
          <form method="post" action="{{ route('os.solicitacoes.rejeitar', $ss) }}" class="ss-analise-bloco ss-rejeitar">
            @csrf
            <label>Motivo da rejeição <input name="motivo_rejeicao" maxlength="500" required placeholder="O motivo vai para o solicitante"></label>
            <button class="botao secundario" type="submit">Rejeitar</button>
          </form>
        @endif
        @if ($podeCancelar)
          <form method="post" action="{{ route('os.solicitacoes.cancelar', $ss) }}" class="ss-analise-bloco" onsubmit="return confirm('Cancelar esta solicitação?')">
            @csrf
            <button class="botao secundario" type="submit">Cancelar solicitação</button>
          </form>
        @endif
      </div>
    @endif
  @endif
</section>

<section class="cartao">
  <h2>Histórico</h2>
  @include('manutencao._historico', ['historico' => $historico])
</section>
@endsection
