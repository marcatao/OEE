{{-- Conteúdo do Painel TV - Ferramentaria (trocado a cada 30 s). Uma coluna por etapa ativa (com o contador de cards) e
     UM CARD POR LOTE de peças, pela prioridade do componente. Card (18/12/2026, prévia aprovada): foto do componente no
     topo, de ponta a ponta, com o selo "P#" (botão do seletor 1–50 só para os Gestores e o Administrador de Ferramentaria)
     e "x/y pç" (lote dividido) sobre a foto; título (abre a OS), OS nº, Prazo, estado do lote (Andamento, Pendente, Parado,
     Concluído), barra do status com %, START (pop-up no próprio painel) e OK. Card com apontamento aberto = borda verde +
     quem aponta sobre a foto; clicar nele abre o pop-up de encerramento. Os dados dos pop-ups vão em `data-ferr-lote`
     (PainelFerramentaria::cartao). Variáveis: $etapas, $colunas, $rodando, $agora, $total, $cores, $pecasTotais,
     $prioridades, $dadosCards, $abertos. --}}
@use('App\Models\Ferramentaria\LoteFerramentaria')
@php($hoje = $agora->format('Y-m-d'))
@if ($etapas->isEmpty())
  <p class="tv-vazio">Nenhuma etapa ativa (Ferramentaria › Etapas).</p>
@else
<div class="ferr-kanban" style="--ferr-colunas: {{ $etapas->count() }}">
  @foreach ($etapas as $etapa)
    @php($cards = $colunas[(int) $etapa->id] ?? collect())
    <section class="ferr-coluna" aria-label="Etapa {{ $etapa->nome }}">
      <header class="ferr-coluna-cab"><span>{{ $etapa->nome }}</span><span class="ferr-contador" title="Cards nesta etapa">{{ $cards->count() }}</span></header>
      <div class="ferr-coluna-cards" data-tv-rolar>
        @foreach ($cards as $lote)
          @php($c = $lote->item)
          @php($os = $c->ordemServico)
          @php($pct = $c->percentual())
          @php($cor = $cores[(int) $c->id] ?? null)
          @php($atrasado = $os?->prazo_entrega && $os->prazo_entrega->format('Y-m-d') < $hoje)
          @php($emCurso = isset($rodando[(int) $lote->id]))
          @php($quemAponta = collect($abertos[(int) $lote->id] ?? [])->map(fn ($a) => $a->mantenedor?->nomeExibicao())->filter()->unique()->join(', '))
          <article @class(['ferr-card', 'ferr-card-lote', 'ferr-card-rodando' => $emCurso, 'ferr-card-parado' => $lote->parado(), 'ferr-cor-'.$cor => $cor])
            data-ferr-lote="{{ json_encode($dadosCards[(int) $lote->id] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
            @if ($emCurso) data-ferr-encerrar tabindex="0" aria-label="{{ $c->nome() }}: apontamento em andamento ({{ $quemAponta }}). Abrir o encerramento." @endif>
            <div class="ferr-card-foto">
              @if ($c->imagem_caminho)
                <img src="{{ route('ferramentaria.componentes.imagem', $c->id) }}" alt="" loading="lazy">
              @else
                <span class="ferr-card-sem-foto" aria-hidden="true">⚙<small>sem imagem</small></span>
              @endif
              @if ($prioridades)
                <button type="button" class="ferr-selo-prioridade ferr-prio-botao" data-prioridade-url="{{ route('ferramentaria.componentes.prioridade', $c->id) }}"
                  data-prioridade-atual="{{ $c->prioridade }}" data-prioridade-nome="{{ $c->nome() }} · {{ $os?->numeroFormatado() }}"
                  aria-label="Mudar a prioridade de {{ $c->nome() }} (agora {{ $c->prioridade }})" title="Mudar a prioridade">⇅ P{{ $c->prioridade }}</button>
              @else
                <b class="ferr-selo-prioridade" title="Prioridade">P{{ $c->prioridade }}</b>
              @endif
              @if ($cor)<b class="ferr-selo-pecas" title="{{ $lote->quantidade }} de {{ $pecasTotais[(int) $c->id] }} peças">{{ $lote->quantidade }}/{{ $pecasTotais[(int) $c->id] }} pç</b>@endif
              @if ($emCurso)<b class="ferr-selo-apontando">● {{ $quemAponta ?: 'Apontando' }}</b>@endif
            </div>
            <div class="ferr-card-texto ferr-card-texto-lote">
              <p class="ferr-card-nome"><a class="ferr-card-link" href="{{ route('os.ordens.show', $c->ordem_servico_id) }}#lote-{{ $lote->id }}" target="_blank" rel="noopener"><u>{{ $c->nome() }}</u></a></p>
              <p>OS nº <strong>{{ str_pad((string) $c->ordem_servico_id, 6, '0', STR_PAD_LEFT) }}</strong></p>
              <p>Prazo: <strong @class(['ferr-atrasado' => $atrasado])>{{ $os?->prazo_entrega?->format('d/m/Y') ?? '—' }}</strong></p>
              <span class="ferr-estado ferr-estado-{{ $lote->estado }}">{{ mb_strtoupper(LoteFerramentaria::ESTADOS[$lote->estado] ?? $lote->estado) }}</span>
              <span class="ferr-card-status"><span class="ferr-card-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Status do componente"><b style="width:{{ $pct }}%"></b></span>
                <small class="ferr-card-suave">{{ $pct }}%</small></span>
            </div>
            <div class="ferr-card-acoes">
              <button type="button" class="ferr-start" data-ferr-start>START</button>
              {{-- OK (21/12/2026): pop-up no próprio painel (Quem → Encerrar horas | Passar peças), sem ir para o Apontar horas. --}}
              <button type="button" class="ferr-ok" data-ferr-ok>OK</button>
            </div>
          </article>
        @endforeach
      </div>
    </section>
  @endforeach
</div>
@endif
<script type="application/json" data-ferr-prioridades>@json((object) $prioridades)</script>
{{-- "Quem" dos pop-ups, com quem já está apontando (atualiza junto com os cards a cada 30 s). --}}
<script type="application/json" data-ferr-quem>@json(['opcoes' => $quem, 'eu' => $meuMantenedorId])</script>
