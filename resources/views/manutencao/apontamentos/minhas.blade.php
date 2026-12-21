@extends('layouts.portal')

@section('titulo', 'Apontar horas')

@use('App\Services\Manutencao\HorasManutencao')
@use('App\Services\Manutencao\FilaApontamento')

@section('conteudo')
{{-- Parâmetros que ficam na URL: o mantenedor escolhido ("como") e os filtros da lista. --}}
@php($como = $outro ? $mantenedor->id : null)
<section class="cartao">
  <p class="trilha">Ordens de serviço</p>
  <h1>Apontar horas</h1>
  @include('manutencao._erros')
  @if (! $mantenedor)
    <p class="aviso erro">Seu login não está ligado a um mantenedor. Peça para um administrador ligar em Ordens de serviço › Mantenedores.</p>
  @else
    <div class="ap-cabecalho">
      <p class="suave">{{ $mantenedor->nome }} · jornada {{ $cabecalho['jornada'] }}. Hoje: <strong>{{ HorasManutencao::hhmm($cabecalho['hoje_minutos']) }}</strong> apontadas.</p>
      {{-- "Apontar como": igual ao select da tela da OS (só quem aprova OS escolhe outro mantenedor). --}}
      @if ($opcoes->count() > 1)
        <form method="get" class="ap-como">
          @foreach (['de' => $filtros['de'], 'ate' => $filtros['ate'], 'responsavel' => $filtros['responsavel'] !== 'todas' ? $filtros['responsavel'] : null] as $c => $v)
            @if ($v)<input type="hidden" name="{{ $c }}" value="{{ $v }}">@endif
          @endforeach
          @foreach ($filtros['situacoes'] as $s)<input type="hidden" name="situacoes[]" value="{{ $s }}">@endforeach
          <label>Apontar como:
            <select name="mantenedor" data-busca onchange="this.form.submit()">
              @foreach ($opcoes as $m)<option value="{{ $eu && (int) $m->id === (int) $eu->id ? '' : $m->id }}" @selected((int) $m->id === (int) $mantenedor->id)>{{ FilaApontamento::rotulo($m, auth()->user()) }}</option>@endforeach
            </select></label>
          <noscript><button class="botao pequeno" type="submit">Trocar</button></noscript>
        </form>
      @endif
    </div>
    @if ($outro)<p class="aviso">Você está apontando como <strong>{{ $mantenedor->nome }}</strong>: os botões "Iniciar" começam o apontamento para {{ $mantenedor->nomeExibicao() }} (o "lançado por" fica com o seu nome).</p>@endif
  @endif

  @if ($rodando)
    {{-- Apontamento em andamento (pedido do usuário em 17/12/2026): faixa com o selo, a OS, o início e o cronômetro;
         descrição com dica e exemplo; "Concluir a OS também" num card ao lado. Mesmo formulário e regras de antes. --}}
    <div class="ap-rodando">
      <div class="ap-rodando-faixa">
        <span class="ap-selo-andamento">Em andamento</span>
        <a href="{{ route('os.ordens.show', $rodando->ordem_servico_id) }}"><strong>{{ $rodando->ordemServico?->numeroFormatado() }}</strong></a>
        <span class="suave">Iniciado em {{ $rodando->inicio?->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') }} às {{ $rodando->inicio?->setTimezone(config('oee.fuso_exibicao'))->format('H:i') }}</span>
        <div class="ap-rodando-tempo"><small>Tempo decorrido</small>
          <strong data-cronometro-desde="{{ $rodando->inicio?->getTimestamp() }}" aria-live="off">{{ HorasManutencao::hhmm($rodando->minutosTotais()) }}</strong></div>
      </div>
      @php($loteRodando = $ferrRodando && $rodando->ferr_lote_id ? $ferrRodando->lotes->firstWhere('id', (int) $rodando->ferr_lote_id) : null)
      @if ($ferrRodando)
        {{-- Ferramentaria (18/12/2026, prévia aprovada): o que está sendo apontado — foto, componente, lote e etapa. --}}
        <div class="ap-rodando-ferr">
          <span class="ap-rodando-ferr-foto">
            @if ($ferrRodando->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $ferrRodando->id) }}" alt="">@else<span aria-hidden="true">⚙</span>@endif
          </span>
          <span><strong>{{ $ferrRodando->nome() }}</strong>
            <small class="suave">@if ($loteRodando)Lote <b>{{ $loteRodando->quantidade < (int) $ferrRodando->quantidade ? $loteRodando->quantidade.' de '.$ferrRodando->quantidade : $loteRodando->quantidade }} pç</b>
              · Etapa <b>{{ $loteRodando->etapaAtual?->nome ?? 'concluída' }}</b> · {{ $loteRodando->rotuloEstado() }}@endif
              · {{ $rodando->mantenedor()->withoutGlobalScopes()->value('nome') }}</small></span>
        </div>
      @endif
      <form method="post" action="{{ route('os.apontamentos.encerrar', $rodando) }}" class="ap-rodando-corpo">
        @csrf
        <label class="ap-rodando-descricao"><strong>Descrição do serviço prestado</strong>
          <small class="suave">Conte o que foi feito, as peças trocadas e o que ficou pendente.</small>
          <textarea name="descricao" rows="4" maxlength="1000" required data-rotulo="Descrição do serviço prestado"
            placeholder="Ex.: Troquei o rolamento do motor principal e ajustei a correia. Máquina testada e liberada.">{{ old('descricao', $rodando->descricao) }}</textarea></label>
        <label class="ap-rodando-concluir"><input type="checkbox" name="concluir_os" value="1">
          <span><strong>Concluir a OS também</strong><small>Marque se o serviço terminou. Desmarcado, encerra só este apontamento e a OS continua aberta.</small></span></label>
        <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'cronometro']) Encerrar apontamento</button>
          @if ($loteRodando && ! $loteRodando->concluido_em && \App\Services\Ferramentaria\ComponentesFerramentaria::podeMexer(auth()->user(), $ferrRodando))
            {{-- OK do lote (Ferramentaria, 17/12/2026): encerra este apontamento (com a descrição) e conclui a etapa atual
                 para as peças do lote, se ninguém mais estiver apontando nele; o lote vai para a próxima etapa do roteiro. --}}
            <button class="botao secundario" type="submit" formaction="{{ route('ferramentaria.lotes.ok', $loteRodando->id) }}"
              name="voltar" value="apontar">@include('layouts.partials.icone', ['nome' => 'check']) OK — {{ $loteRodando->etapaAtual?->nome }} ({{ $loteRodando->rotuloPecas() }})</button>
          @endif
        </div>
        @if ($ferrRodando)<input type="hidden" name="mantenedor_id" value="{{ $rodando->mantenedor_id }}">@endif
      </form>
      @if ($ferrRodando)
        @include('ferramentaria._controles-apontar', ['item' => $ferrRodando, 'prioridades' => $ferrPrioridades, 'mantenedorId' => $rodando->mantenedor_id, 'loteId' => $lotePedido])
      @endif
    </div>
    <script>
      // Cronômetro hh:mm:ss do apontamento em andamento (conta no navegador desde o início gravado).
      document.querySelectorAll('[data-cronometro-desde]').forEach(function (el) {
        var desde = parseInt(el.dataset.cronometroDesde, 10) * 1000;
        function dois(n) { return String(n).padStart(2, '0'); }
        function mostrar() {
          var s = Math.max(0, Math.floor((Date.now() - desde) / 1000));
          el.textContent = dois(Math.floor(s / 3600)) + ':' + dois(Math.floor(s / 60) % 60) + ':' + dois(s % 60);
        }
        if (desde) { mostrar(); setInterval(mostrar, 1000); }
      });
    </script>
  @endif
</section>

@if ($escolha)
  {{-- Card "Apontar horas" (17/12/2026): abre ao entrar pelo menu; confirmar abre esta tela filtrada para quem foi
       escolhido (as OS dele e as sem responsável). 18/12/2026: NÃO trava o menu (janela não modal: dá para navegar
       para outras páginas), tem X e Esc para fechar e não abre para quem já tem apontamento rodando. --}}
  <dialog class="dialogo ap-escolha" id="ap-escolha" aria-labelledby="ap-escolha-titulo">
    <button type="button" class="ap-escolha-fechar" data-ap-fechar aria-label="Fechar (Esc)" title="Fechar (Esc)">&times;</button>
    <form method="get" action="{{ route('os.minhas') }}">
      <input type="hidden" name="escolhido" value="1">
      @if ($filtros['unidade'])<input type="hidden" name="unidade" value="{{ $filtros['unidade'] }}">@endif
      <h2 id="ap-escolha-titulo">Apontar horas</h2>
      @php($primeira = $escolha->first())
      <div class="ap-escolha-pessoa">
        <div><strong data-ap-nome>{{ $primeira['mantenedor']->nomeExibicao() }}</strong><small class="suave">Jornada <span data-ap-jornada>{{ $primeira['jornada'] }}</span></small></div>
        <span class="ap-escolha-selo">Hoje: <span data-ap-hoje>{{ HorasManutencao::hhmm($primeira['hoje_minutos']) }}</span> apontadas</span>
      </div>
      <fieldset class="ap-escolha-lista">
        <legend>Apontar como</legend>
        @if ($escolha->count() > 8)<input type="search" class="ap-escolha-busca" placeholder="Buscar pelo nome…" aria-label="Buscar mantenedor" data-ap-busca>@endif
        <div class="ap-escolha-opcoes" @if ($escolha->count() > 4) tabindex="0" role="region" aria-label="Mantenedores" @endif>
          @foreach ($escolha as $i => $o)
            @php($m = $o['mantenedor'])
            <label class="ap-escolha-opcao" data-ap-opcao data-nome="{{ mb_strtolower($m->nomeExibicao()) }}">
              <input type="radio" name="mantenedor" value="{{ $o['eu'] ? '' : $m->id }}" @checked($i === 0)
                data-nome-exibir="{{ $m->nomeExibicao() }}" data-jornada="{{ $o['jornada'] }}" data-hoje="{{ HorasManutencao::hhmm($o['hoje_minutos']) }}">
              @if ($m->usuario)@include('partials.avatar', ['usuario' => $m->usuario])@else<span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($m->nomeExibicao(), 0, 1)) }}</span>@endif
              <span><strong>{{ $m->nomeExibicao() }}</strong><small class="suave">{{ $o['eu'] ? 'Usuário atual • Apontamento pessoal' : 'Mantenedor • Apontar por ele' }}</small></span>
            </label>
          @endforeach
        </div>
      </fieldset>
      <button class="botao ap-escolha-confirmar" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Confirmar apontamento</button>
    </form>
  </dialog>
  <script>
    (function () {
      var d = document.getElementById('ap-escolha');
      if (!d || !d.show) return;
      // Não modal (18/12/2026): o menu e o resto da página continuam clicáveis. X ou Esc: a tela continua como a
      // pessoa logada (o mesmo que confirmar com ela).
      d.show();
      var confirmar = d.querySelector('.ap-escolha-confirmar');
      if (confirmar) confirmar.focus();
      d.querySelector('[data-ap-fechar]').addEventListener('click', function () { d.close(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && d.open) d.close(); });
      d.querySelectorAll('input[name="mantenedor"]').forEach(function (r) {
        r.addEventListener('change', function () {
          d.querySelector('[data-ap-nome]').textContent = r.dataset.nomeExibir;
          d.querySelector('[data-ap-jornada]').textContent = r.dataset.jornada;
          d.querySelector('[data-ap-hoje]').textContent = r.dataset.hoje;
        });
      });
      var busca = d.querySelector('[data-ap-busca]');
      if (busca) busca.addEventListener('input', function () {
        var t = busca.value.trim().toLowerCase();
        d.querySelectorAll('[data-ap-opcao]').forEach(function (o) { o.hidden = t !== '' && o.dataset.nome.indexOf(t) < 0; });
      });
    })();
  </script>
@endif

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>OS para atender</h2>
    <span class="suave">{{ $ordens->count() }} {{ $ordens->count() === 1 ? 'OS encontrada' : 'OS encontradas' }}</span>
  </div>
  {{-- "Todas as OS das minhas áreas executantes" (pedido do usuário em 21/12/2026; FilaApontamento `areas`): marcado =
       todas as OS das áreas em que o mantenedor escolhido está cadastrado; desmarcado = como antes. --}}
  <div class="ap-escopo">
    <p class="suave">{{ $outro ? 'As de '.$mantenedor->nome : 'As suas' }} e as ainda sem responsável, por prioridade.</p>
    @if ($mantenedor)
      <label class="ap-chip"><input type="checkbox" name="areas" value="1" form="ap-filtros" data-auto-enviar @checked($filtros['areas'])>
        <span>Todas as OS das {{ $outro ? 'áreas executantes de '.$mantenedor->nome : 'minhas áreas executantes' }}@if ($mantenedor->areas->isNotEmpty()) ({{ $mantenedor->areas->pluck('nome')->join(', ') }})@endif</span></label>
    @endif
  </div>

  {{-- Filtros (valem para o mantenedor escolhido acima; ficam na URL). --}}
  <form method="get" class="filtros ap-filtros" id="ap-filtros">
    @if ($como)<input type="hidden" name="mantenedor" value="{{ $como }}">@endif
    @if ($filtros['unidade'])<input type="hidden" name="unidade" value="{{ $filtros['unidade'] }}">@endif
    <label>Emitida de <input type="date" name="de" value="{{ $filtros['de'] }}"></label>
    <label>até <input type="date" name="ate" value="{{ $filtros['ate'] }}"></label>
    <fieldset class="ap-chips">
      <legend>Situação</legend>
      @foreach (FilaApontamento::SITUACOES as $v => $r)
        <label class="ap-chip"><input type="checkbox" name="situacoes[]" value="{{ $v }}" @checked(in_array($v, $filtros['situacoes'], true))> <span>{{ $r }}</span></label>
      @endforeach
    </fieldset>
    <label>Responsável
      <select name="responsavel">
        @foreach (FilaApontamento::RESPONSAVEL as $v => $r)<option value="{{ $v }}" @selected($filtros['responsavel'] === $v)>{{ $r }}</option>@endforeach
      </select></label>
    <div class="acoes">
      <button class="botao pequeno" type="submit">Filtrar</button>
      <a class="botao pequeno secundario" href="{{ route('os.minhas', ['mantenedor' => $como ?? '']) }}">Limpar</a>
    </div>
  </form>

  <div class="os-lista-cartoes">
  @forelse ($ordens as $os)
    @php($equipe = $os->mantenedoresAtribuidos())
    @php($compsOs = $ferr->where('ordem_servico_id', $os->id)->values())
    <article @class(['cartao', 'ap-os-pedida' => (int) $os->id === (int) $ordemPedida]) @if ((int) $os->id === (int) $ordemPedida) id="os-pedida" @endif>
      <div class="os-cabecalho"><a href="{{ route('os.ordens.show', $os) }}"><strong>{{ $os->numeroFormatado() }}</strong></a>
        <span class="etiqueta os-{{ $os->status }}">{{ $os->rotuloStatus() }}</span><span class="prioridade-{{ $os->prioridade }}">{{ $os->rotuloPrioridade() }}</span></div>
      <div>@include('manutencao._maquina', ['maquina' => $os->maquina, 'ferramenta' => $os->ferramentaMolde ?? $os->ferramenta, 'itemTi' => $os->itemTi, 'ativoManutencao' => $os->ativoManutencao, 'local' => $os->local])@if ($os->maquina_parada) <span class="os-parada">parada</span>@endif</div>
      @if ($os->titulo)<strong>{{ $os->titulo }}</strong>@endif
      <div class="suave">{{ \Illuminate\Support\Str::limit($os->descricao, 140) }}</div>
      <div class="ap-cartao-rodape">
        <small class="suave" title="@dataHora($os->criado_em)">Emitida em {{ $os->criado_em?->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') }}</small>
        <span class="ap-equipe" title="{{ $equipe->map(fn ($m) => $m->nome)->join(', ') ?: 'Sem responsável' }}">
          @forelse ($equipe as $m)
            @if ($m->usuario)@include('partials.avatar', ['usuario' => $m->usuario])@endif<small>{{ $m->nomeExibicao() }}</small>
          @empty
            <small class="suave">Sem responsável</small>
          @endforelse
        </span>
      </div>
      @if (! $rodando && (int) $os->id === (int) $ordemPedida && ($pedidoItem = $compsOs->firstWhere('id', $componentePedido)))
        @include('ferramentaria._controles-apontar', ['item' => $pedidoItem, 'mantenedorId' => $mantenedor?->id, 'loteId' => $lotePedido,
          'prioridades' => \App\Services\Ferramentaria\ComponentesFerramentaria::podeMudarPrioridade(auth()->user(), $pedidoItem) ? app(\App\Services\Ferramentaria\ComponentesFerramentaria::class)->listaPrioridades() : []])
      @endif
      @if ($mantenedor && ! $rodando && ($podeIniciar[$os->id] ?? false))
        <form method="post" action="{{ route('os.apontamentos.iniciar', $os) }}">@csrf
          @if ($outro)<input type="hidden" name="mantenedor_id" value="{{ $mantenedor->id }}">@endif
          @if ($compsOs->isNotEmpty())
            {{-- Ferramentaria (17/12/2026): o apontamento é num LOTE de peças (o do START do painel já vem escolhido). --}}
            <label>Lote de peças
              <select name="lote_id" required data-rotulo="Lote de peças">
                <option value="">Escolha o lote…</option>
                @foreach ($compsOs->whereNull('concluido_em') as $co)
                  @foreach ($co->lotes->whereNull('concluido_em') as $lt)
                    <option value="{{ $lt->id }}" @selected((int) $lt->id === (int) $lotePedido || (! $lotePedido && (int) $co->id === (int) $componentePedido && $co->lotes->whereNull('concluido_em')->count() === 1))>P{{ $co->prioridade }} · {{ $co->nome() }} — {{ $lt->rotuloPecas() }} em {{ $lt->etapaAtual?->nome }}@php($feitasLt = $co->etapas->filter(fn ($e) => $lt->concluiu((int) $e->etapa_id))->map(fn ($e) => $e->etapa?->nome))@if ($feitasLt->isNotEmpty()) (✓ {{ $feitasLt->join(', ') }})@endif{{ $lt->parado() ? ' · parado' : '' }}</option>
                  @endforeach
                @endforeach
              </select></label>
          @endif
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'cronometro']) Iniciar{{ $outro ? ' para '.$mantenedor->nomeExibicao() : '' }}</button></form>
      @endif
    </article>
  @empty
    <p class="suave">Nenhuma OS em aberto {{ $outro ? 'para '.$mantenedor->nome : 'para você' }} com esses filtros.</p>
  @endforelse
  </div>
</section>
@if ($ordemPedida && ! $rodando)
  <script>
    // START/OK do Painel TV da Ferramentaria: vai direto para a OS escolhida.
    (function () { var el = document.getElementById('os-pedida'); if (el) el.scrollIntoView({ block: 'start' }); })();
  </script>
@endif
@endsection
