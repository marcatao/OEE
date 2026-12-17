{{-- Roteiro de um componente na 2ª aprovação (17/12/2026): todas as etapas ATIVAS; marcar inclui a etapa na posição da
     ordem do cadastro; arrastar (ou ↑ ↓, pelo teclado) muda a ordem só deste componente. O envio segue a ordem da tela
     (etapas[chave][] = ids na ordem do roteiro). JS em ferramentaria._aprovacao-etapas. Variáveis: $chave (id do componente
     ou "novo-N"), $marcadas (ids na ordem), $ferr (etapas). --}}
@php($posicao = $ferr['etapas']->pluck('id')->map(fn ($id) => (int) $id)->flip())
@php($ordenadas = collect($marcadas)->map(fn ($id) => $ferr['etapas']->first(fn ($e) => (int) $e->id === (int) $id))->filter()
  ->concat($ferr['etapas']->reject(fn ($e) => in_array((int) $e->id, $marcadas, true)))->unique('id'))
<div class="ferr-roteiro-ed" data-roteiro>
  <span class="ferr-roteiro-tit"><strong>Roteiro</strong> <small class="suave">marque as etapas e arraste para mudar a ordem</small></span>
  <ol class="ferr-rot-lista" data-roteiro-lista aria-label="Roteiro do componente">
    @foreach ($ordenadas as $e)
      @php($marcada = in_array((int) $e->id, $marcadas, true))
      <li @class(['ferr-rot-item', 'marcada' => $marcada]) data-etapa data-cadastro="{{ $posicao[(int) $e->id] ?? 99 }}" draggable="{{ $marcada ? 'true' : 'false' }}">
        <span class="ferr-rot-alca" aria-hidden="true">⋮⋮</span>
        <label class="ferr-rot-rotulo"><input type="checkbox" name="etapas[{{ $chave }}][]" value="{{ $e->id }}" @checked($marcada) data-rotulo="Etapa {{ $e->nome }}">
          <span class="ferr-rot-num" data-num aria-hidden="true"></span> <span data-nome>{{ $e->nome }}</span></label>
        <span class="ferr-rot-mover">
          <button type="button" class="botao secundario pequeno" data-subir aria-label="Subir {{ $e->nome }} no roteiro">↑</button>
          <button type="button" class="botao secundario pequeno" data-descer aria-label="Descer {{ $e->nome }} no roteiro">↓</button>
        </span>
      </li>
    @endforeach
  </ol>
  @error('etapas.'.$chave)<p class="erro">{{ $message }}</p>@enderror
</div>
