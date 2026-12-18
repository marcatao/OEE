{{-- Destinos de um gatilho (pedido do usuário em 18/12/2026: linha compacta, clique mostra a lista inteira para
     marcar ou tirar). Na linha: até 3 iniciais + "N usuários" + os nomes; o botão abre o quadro (<dialog>, dentro do
     form do gatilho) com busca, "Selecionados | Todos", marcados no topo, Cancelar (desfaz) e Salvar (envia o form).
     Parâmetros: id, gatilho (nome), titulo, nome (campo, ex.: "usuarios[]"), itens (valor, nome, detalhe, marcado),
     singular, plural, vazio (texto sem nada marcado), busca (placeholder) e semItens. --}}
@php
  $iniciais = function (string $nome): string {
      $partes = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $nome))) ?: [];
      $partes = array_values(array_filter($partes, fn ($p) => mb_strlen($p) > 2 || count($partes) === 1));
      $primeira = mb_substr($partes[0] ?? $nome, 0, 1);
      $ultima = count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '';

      return mb_strtoupper($primeira.$ultima);
  };
  $marcados = collect($itens)->filter(fn ($i) => ! empty($i['marcado']))->values();
  $ordenados = collect($itens)->sortBy(fn ($i) => [empty($i['marcado']) ? 1 : 0, mb_strtolower($i['nome'])])->values();
@endphp
<div class="teams-dest" data-teams-dest data-singular="{{ $singular }}" data-plural="{{ $plural }}" data-vazio="{{ $vazio }}">
  <button type="button" class="teams-dest-botao" data-teams-dest-abrir aria-haspopup="dialog" aria-controls="{{ $id }}">
    <span class="teams-dest-avatares" data-teams-dest-avatares aria-hidden="true">
      @foreach ($marcados->take(3) as $m)<span class="teams-dest-avatar">{{ $iniciais($m['nome']) }}</span>@endforeach
      @if ($marcados->count() > 3)<span class="teams-dest-avatar teams-dest-mais">+{{ $marcados->count() - 3 }}</span>@endif
    </span>
    <span class="teams-dest-resumo">
      <strong data-teams-dest-total>{{ $marcados->isEmpty() ? $vazio : $marcados->count().' '.($marcados->count() === 1 ? $singular : $plural) }}</strong>
      <small class="suave" data-teams-dest-nomes>{{ $marcados->isEmpty() ? 'Clique para escolher' : $marcados->pluck('nome')->map(fn ($n) => \Illuminate\Support\Str::of($n)->explode(' ')->first())->take(3)->implode(', ').($marcados->count() > 3 ? '…' : '') }}</small>
    </span>
    <span class="teams-dest-seta" aria-hidden="true">@include('layouts.partials.icone', ['nome' => 'seta'])</span>
  </button>

  <dialog class="teams-dest-dialogo" id="{{ $id }}" aria-labelledby="{{ $id }}-titulo" data-teams-dest-dialogo>
    <header class="teams-dest-topo">
      <div>
        <small class="suave">{{ $gatilho }}</small>
        <h3 id="{{ $id }}-titulo">{{ $titulo }}</h3>
      </div>
      <button type="button" class="teams-dest-fechar" data-teams-dest-cancelar aria-label="Fechar sem salvar">×</button>
    </header>
    @if (count($itens) > 0)
      <div class="teams-dest-ferramentas">
        <input type="search" data-teams-dest-busca placeholder="{{ $busca }}" aria-label="{{ $busca }}">
        <div class="teams-dest-filtro" role="group" aria-label="Mostrar">
          <button type="button" data-teams-dest-filtro="marcados" aria-pressed="false">Selecionados <span data-teams-dest-n>{{ $marcados->count() }}</span></button>
          <button type="button" data-teams-dest-filtro="todos" aria-pressed="false">Todos <span>{{ count($itens) }}</span></button>
        </div>
      </div>
      <div class="teams-dest-lista" data-teams-dest-lista tabindex="0" role="region" aria-label="{{ $titulo }}">
        @foreach ($ordenados as $item)
          <label class="teams-dest-item" data-teams-dest-item data-texto="{{ mb_strtolower($item['nome'].' '.($item['detalhe'] ?? '')) }}">
            <input type="checkbox" name="{{ $nome }}" value="{{ $item['valor'] }}" @checked(! empty($item['marcado']))>
            <span class="teams-dest-avatar" aria-hidden="true">{{ $iniciais($item['nome']) }}</span>
            <span class="teams-dest-item-texto"><strong>{{ $item['nome'] }}</strong>@if (! empty($item['detalhe']))<small class="suave">{{ $item['detalhe'] }}</small>@endif</span>
          </label>
        @endforeach
        <p class="suave teams-dest-vazio" data-teams-dest-vazio hidden>Ninguém com essa busca.</p>
      </div>
    @else
      <p class="suave teams-dest-sem">{{ $semItens }}</p>
    @endif
    <footer class="teams-dest-rodape">
      <span class="suave" data-teams-dest-contagem aria-live="polite"></span>
      <button type="button" class="botao pequeno secundario" data-teams-dest-cancelar>Cancelar</button>
      <button type="submit" class="botao pequeno">Salvar alterações</button>
    </footer>
  </dialog>
</div>
