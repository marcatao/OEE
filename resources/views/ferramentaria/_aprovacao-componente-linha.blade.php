{{-- Uma linha de componente novo (1ª aprovação; "Adicionar componente" da 2ª). Variáveis: $i (índice), $l (valores), $ferr,
     $campo (prefixo do name: componentes | novos, opcional), $comRoteiro (opcional: lista das etapas, na 2ª aprovação). --}}
@php($campo ??= 'componentes')
<div class="ferr-linha" data-ferr-linha>
  <div class="ferr-linha-imagem">
    @include('ferramentaria._imagem-componente', ['nome' => $campo.'['.$i.'][imagem]'])
  </div>
  <div class="ferr-linha-campos">
    <div class="ferr-linha-cab"><strong data-ferr-numero>Componente</strong>
      <button type="button" class="botao secundario pequeno" data-ferr-remover hidden>Remover</button></div>
    <div class="campos ss-campos alinhar-topo">
      <label class="largo-2">Componente
        <select name="{{ $campo }}[{{ $i }}][componente_id]" required data-busca="Buscar componente por código ou descrição…" data-rotulo="Componente">
          <option value="">Escolha o componente…</option>
          @foreach ($ferr['componentes'] as $c)
            <option value="{{ $c->id }}" @selected((int) ($l['componente_id'] ?? 0) === (int) $c->id)>{{ $c->codigo }} — {{ $c->descricao }}</option>
          @endforeach
        </select>
      </label>
      <label>Quantidade a fabricar
        <input type="number" name="{{ $campo }}[{{ $i }}][quantidade]" min="1" max="100000" required value="{{ $l['quantidade'] ?? 1 }}" data-rotulo="Quantidade a fabricar">
      </label>
      {{-- Prioridade (21/12/2026): só na 2ª aprovação (Gestor da Ferramentaria), nunca na 1ª. --}}
      @if ($comRoteiro ?? false)
      <label>Prioridade
        <select name="{{ $campo }}[{{ $i }}][prioridade]" required data-ferr-prioridade data-rotulo="Prioridade">
          <option value="">Escolha…</option>
          @foreach ($ferr['prioridades'] as $n => $ocupada)
            <option value="{{ $n }}" @selected((int) ($l['prioridade'] ?? 0) === $n)>{{ $n }}{{ $ocupada ? ' — em uso ('.$ocupada.')' : '' }}</option>
          @endforeach
        </select>
        <small class="erro" data-ferr-repetida style="display:none">Prioridade já escolhida em outro componente desta SS.</small>
      </label>
      @endif
    </div>
    @if ($comRoteiro ?? false)
      @include('ferramentaria._roteiro-ordenavel', ['chave' => 'novo-'.$i, 'marcadas' => $marcadasNovo ?? []])
    @endif
  </div>
</div>
