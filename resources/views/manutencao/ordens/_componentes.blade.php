{{-- Box "Componentes" da OS (pedido do usuário em 04/12/2026; só no portal). Regras em ComponentesOrdemServico.
     Cada componente: prioridade, prazo, andamento (100% = concluído), horas homem × máquina e os apontamentos dele;
     as horas somam no total da OS. Com componentes, a OS só conclui com todos em 100% ou cancelados. --}}
@use('App\Models\Manutencao\ComponenteOs')
@use('App\Services\Manutencao\HorasManutencao')
@php
  $ativosComp = $componentesOs->where('situacao', '!=', 'cancelado');
  $mediaComp = $ativosComp->isNotEmpty() ? (int) round($ativosComp->avg('percentual')) : 0;
  $atrasadosComp = $componentesOs->filter->atrasado()->count();
  $totHomem = collect($horasComponentes)->sum('homem');
  $totMaquina = collect($horasComponentes)->sum('maquina');
  $agoraLocal = now(config('oee.fuso_exibicao'))->format('Y-m-d\TH:i');
@endphp
@if ($componentesOs->isNotEmpty() || $podeGerirComponentes)
{{-- Recolhido (10/12/2026): só o título e o resumo; com componentes, já abre. --}}
<details class="cartao os-quadro comp-box" id="componentes" @if ($componentesOs->isNotEmpty()) open @endif>
  <summary class="os-quadro-resumo"><h2>Componentes</h2><span class="suave">· {{ $componentesOs->isEmpty() ? 'nenhum' : $componentesOs->count() }}</span></summary>
  <div class="os-quadro-corpo">
  <div class="titulo-com-acao">
    @if ($componentesOs->isNotEmpty())
      <div class="comp-resumo">
        <span><strong>{{ $componentesOs->count() }}</strong> {{ $componentesOs->count() === 1 ? 'componente' : 'componentes' }}</span>
        <span><strong>{{ $componentesOs->where('situacao', 'concluido')->count() }}</strong> concluído(s)</span>
        @if ($atrasadosComp)<span class="comp-resumo-atraso"><strong>{{ $atrasadosComp }}</strong> com prazo vencido</span>@endif
        <span>Hora homem <strong>{{ HorasManutencao::hhmm($totHomem) }}</strong></span>
        <span>Hora máquina <strong>{{ HorasManutencao::hhmm($totMaquina) }}</strong></span>
      </div>
    @endif
  </div>
  <p class="suave">Partes do equipamento tratadas nesta OS, cada uma com prazo, prioridade, andamento e as próprias horas (que somam
    no total da OS). Com componentes, a OS só pode ser concluída quando todos estiverem em <strong>100%</strong> ou <strong>cancelados</strong>.</p>

  @if ($ativosComp->isNotEmpty())
    <div class="comp-geral" title="Média do andamento dos componentes (sem os cancelados)">
      <span>Andamento geral</span>
      <div class="barra"><div style="width: {{ $mediaComp }}%; background: var(--primaria)"></div></div>
      <strong>{{ $mediaComp }}%</strong>
    </div>
  @endif

  @if ($podeGerirComponentes)
    <form method="post" action="{{ route('os.componentes-os.store', $os) }}" class="filtros comp-incluir">
      @csrf
      <label class="comp-campo-componente">Incluir componente
        <select name="componente_id" required data-busca="Buscar componente pelo código, descrição ou máquina…">
          <option value="">Escolha…</option>
          @foreach ($componentesDisponiveis as $cd)
            <option value="{{ $cd->id }}" @selected((int) old('componente_id') === $cd->id)>{{ $cd->rotulo() }}@if ($cd->maquina) · {{ $cd->maquina->nome }}@endif</option>
          @endforeach
        </select></label>
      <label>Prioridade
        <select name="prioridade" required>
          @foreach (ComponenteOs::PRIORIDADES as $v => $r)<option value="{{ $v }}" @selected(old('prioridade', 'media') === $v)>{{ $r }}</option>@endforeach
        </select></label>
      <label>Prazo limite <input type="date" name="prazo" value="{{ old('prazo') }}"></label>
      <label>Andamento (%) <input type="number" name="percentual" min="0" max="100" step="5" value="{{ old('percentual', 0) }}" style="width:6rem"></label>
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Incluir</button>
    </form>
    @if ($componentesDisponiveis->isEmpty())
      <p class="suave"><small>Nenhum outro componente ativo desta unidade para incluir.@if (auth()->user()->ehAdmin()) Cadastre em <a href="{{ route('os.cadastros.componentes') }}">Ordens de serviço › Componentes</a>.@endif</small></p>
    @endif
  @endif

  <div class="comp-lista">
  @forelse ($componentesOs as $co)
    @php $h = $horasComponentes[$co->id] ?? ['homem' => 0, 'maquina' => 0, 'total' => 0, 'apontamentos' => collect()]; @endphp
    @php $podeMexer = $podeGerirComponentes && $co->situacao !== 'cancelado'; @endphp
    <article @class(['comp-item', 'comp-item-atrasado' => $co->atrasado(), 'comp-item-cancelado' => $co->situacao === 'cancelado', 'comp-item-concluido' => $co->situacao === 'concluido'])>
      <div class="comp-cabeca">
        <div class="comp-nome">
          <strong>{{ $co->componente?->codigo }}</strong> <span>{{ $co->componente?->descricao }}</span>
          @if ($co->componente?->maquina)<small class="suave">{{ $co->componente->maquina->nome }}</small>@endif
        </div>
        <div class="comp-chips">
          <span class="etiqueta prioridade-{{ $co->prioridade }}">Prioridade {{ mb_strtolower($co->rotuloPrioridade()) }}</span>
          <span class="etiqueta comp-{{ $co->situacao }}">{{ $co->rotuloSituacao() }}</span>
          @if ($co->atrasado())<span class="etiqueta comp-atrasado">Atrasado {{ $co->diasAtraso() }} {{ $co->diasAtraso() === 1 ? 'dia' : 'dias' }}</span>@endif
        </div>
      </div>

      <div class="comp-dados">
        <div class="comp-progresso">
          <div class="barra" role="progressbar" aria-valuenow="{{ $co->percentual }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento de {{ $co->componente?->codigo }}">
            <div style="width: {{ $co->percentual }}%; background: {{ $co->situacao === 'concluido' ? 'var(--ok)' : ($co->atrasado() ? 'var(--erro)' : 'var(--primaria)') }}"></div>
          </div>
          <strong>{{ $co->percentual }}%</strong>
        </div>
        <dl class="comp-numeros">
          <div><dt>Prazo</dt><dd>{{ $co->prazo?->format('d/m/Y') ?? 'sem prazo' }}</dd></div>
          <div><dt>Hora homem</dt><dd>{{ HorasManutencao::hhmm($h['homem']) }}</dd></div>
          <div><dt>Hora máquina</dt><dd>{{ HorasManutencao::hhmm($h['maquina']) }}</dd></div>
          @if ($co->concluido_em)<div><dt>Concluído em</dt><dd>@dataHora($co->concluido_em)</dd></div>@endif
        </dl>
      </div>
      @if ($co->observacao)<p class="comp-obs">{{ $co->observacao }}</p>@endif
      @if ($co->situacao === 'cancelado' && $co->cancelamento_motivo)<p class="comp-obs">Cancelado: {{ $co->cancelamento_motivo }}</p>@endif

      @if ($podeMexer)
        {{-- Andamento rápido: arrastar e salvar (100% conclui o componente). --}}
        <form method="post" action="{{ route('os.componentes-os.update', $co) }}" class="comp-rapido">
          @csrf @method('put')
          <input type="hidden" name="prioridade" value="{{ $co->prioridade }}">
          <input type="hidden" name="prazo" value="{{ $co->prazo?->format('Y-m-d') }}">
          <input type="hidden" name="observacao" value="{{ $co->observacao }}">
          <label>Andamento
            <input type="range" name="percentual" min="0" max="100" step="5" value="{{ $co->percentual }}" data-comp-faixa aria-label="Andamento de {{ $co->componente?->codigo }} em %">
            <output data-comp-valor>{{ $co->percentual }}%</output></label>
          <button class="botao pequeno" type="submit">Salvar andamento</button>
        </form>
      @endif

      <div class="comp-acoes">
        @if ($podeMexer)
          <details class="comp-painel"><summary class="botao pequeno secundario">Editar</summary>
            <form method="post" action="{{ route('os.componentes-os.update', $co) }}" class="filtros">
              @csrf @method('put')
              <label>Prioridade <select name="prioridade" required>@foreach (ComponenteOs::PRIORIDADES as $v => $r)<option value="{{ $v }}" @selected($co->prioridade === $v)>{{ $r }}</option>@endforeach</select></label>
              <label>Prazo limite <input type="date" name="prazo" value="{{ $co->prazo?->format('Y-m-d') }}"></label>
              <label>Andamento (%) <input type="number" name="percentual" min="0" max="100" required value="{{ $co->percentual }}" style="width:6rem"></label>
              <label class="largo">Observação <input name="observacao" maxlength="500" value="{{ $co->observacao }}"></label>
              <button class="botao pequeno" type="submit">Salvar</button>
            </form>
          </details>
          <details class="comp-painel"><summary class="botao pequeno secundario">@include('layouts.partials.icone', ['nome' => 'cronometro']) Apontar horas</summary>
            <form method="post" action="{{ route('os.componentes-os.horas', $co) }}" class="filtros">
              @csrf
              <label>Mantenedor
                <select name="mantenedor_id" required data-busca="Buscar mantenedor…">
                  @if (! $podeAprovar && $meuMantenedor)
                    <option value="{{ $meuMantenedor->id }}">{{ $meuMantenedor->nomeExibicao() }} ({{ mb_strtolower($meuMantenedor->rotuloTipoHora()) }})</option>
                  @else
                    <option value="">Escolha…</option>
                    @foreach ($mantenedoresUnidade as $mu)<option value="{{ $mu->id }}" @selected((int) $meuMantenedor?->id === (int) $mu->id)>{{ $mu->nomeExibicao() }} ({{ mb_strtolower($mu->rotuloTipoHora()) }})</option>@endforeach
                  @endif
                </select></label>
              <label>Início <input type="datetime-local" name="inicio" required max="{{ $agoraLocal }}"></label>
              <label>Fim <input type="datetime-local" name="fim" required max="{{ $agoraLocal }}"></label>
              <label class="largo">O que foi feito <input name="descricao" maxlength="1000"></label>
              <button class="botao pequeno" type="submit">Lançar horas</button>
            </form>
          </details>
          <details class="comp-painel"><summary class="botao pequeno secundario">Cancelar</summary>
            <form method="post" action="{{ route('os.componentes-os.cancelar', $co) }}" class="filtros">
              @csrf
              <label class="largo">Motivo do cancelamento <input name="motivo" maxlength="500" required></label>
              <button class="botao pequeno secundario" type="submit">Cancelar componente</button>
            </form>
          </details>
          @if ($h['apontamentos']->isEmpty())
            <form method="post" action="{{ route('os.componentes-os.destroy', $co) }}" onsubmit="return confirm(@js('Excluir o componente '.$co->componente?->codigo.' desta OS?'))">
              @csrf @method('delete')
              <button class="botao pequeno secundario" type="submit" title="Só sem horas apontadas">@include('layouts.partials.icone', ['nome' => 'lixeira']) Excluir</button>
            </form>
          @endif
        @elseif ($podeGerirComponentes && $co->situacao === 'cancelado')
          <form method="post" action="{{ route('os.componentes-os.reativar', $co) }}">
            @csrf<button class="botao pequeno secundario" type="submit">Reativar</button>
          </form>
        @endif
      </div>

      @if ($h['apontamentos']->isNotEmpty())
        <details class="comp-apontamentos">
          <summary>Apontamentos deste componente ({{ $h['apontamentos']->count() }}) · total {{ HorasManutencao::hhmm($h['total']) }}</summary>
          <div class="rolagem" tabindex="0" role="region" aria-label="Apontamentos de {{ $co->componente?->codigo }}">
          <table class="tabela">
            <thead><tr><th>Mantenedor</th><th>Tipo</th><th>Início</th><th>Fim</th><th class="num">Normal</th><th class="num">Extra</th><th>O que foi feito</th><th>Lançado por</th></tr></thead>
            <tbody>
            @foreach ($h['apontamentos'] as $ap)
              <tr>
                <td>{{ $ap->mantenedor?->nomeExibicao() }}</td>
                <td><span @class(['etiqueta', 'tipo-hora-maquina' => $ap->mantenedor?->horaMaquina()])>{{ $ap->mantenedor?->rotuloTipoHora() }}</span></td>
                <td>@dataHora($ap->inicio)</td>
                <td>@if ($ap->fim) @dataHora($ap->fim) @else <span class="etiqueta os-em_execucao">rodando</span> @endif</td>
                <td class="num">{{ HorasManutencao::hhmm($ap->fim ? $ap->minutos_normais : $ap->minutosTotais()) }}</td>
                <td class="num">{{ $ap->fim ? HorasManutencao::hhmm($ap->minutos_extras) : '' }}</td>
                <td class="os-texto">{{ $ap->descricao }}</td>
                <td>{{ $ap->criadoPor?->nome }}</td>
              </tr>
            @endforeach
            </tbody>
          </table>
          </div>
        </details>
      @endif
    </article>
  @empty
    <p class="suave">Nenhum componente nesta OS.</p>
  @endforelse
  </div>
  </div>
</details>
<script>
  // Andamento rápido: mostra o % enquanto arrasta.
  document.querySelectorAll('[data-comp-faixa]').forEach(function (f) {
    var saida = f.parentNode.querySelector('[data-comp-valor]');
    f.addEventListener('input', function () { saida.textContent = f.value + '%'; });
  });
</script>
@endif
