{{-- Uma linha do passo "Componentes" da 1ª aprovação. Variáveis: $i (índice), $l (valores), $ferr. --}}
<div class="ferr-linha" data-ferr-linha>
  <div class="ferr-linha-imagem">
    <span class="ferr-previa" data-ferr-previa>Sem imagem</span>
    <label class="ferr-imagem-campo">Imagem <small class="suave">(1, até 20 MB)</small>
      <input type="file" name="componentes[{{ $i }}][imagem]" accept="image/*" aria-label="Imagem do componente">
    </label>
  </div>
  <div class="ferr-linha-campos">
    <div class="ferr-linha-cab"><strong data-ferr-numero>Componente</strong>
      <button type="button" class="botao secundario pequeno" data-ferr-remover hidden>Remover</button></div>
    <div class="campos ss-campos alinhar-topo">
      <label class="largo-2">Componente
        <select name="componentes[{{ $i }}][componente_id]" required data-busca="Buscar componente por código ou descrição…" data-rotulo="Componente">
          <option value="">Escolha o componente…</option>
          @foreach ($ferr['componentes'] as $c)
            <option value="{{ $c->id }}" @selected((int) ($l['componente_id'] ?? 0) === (int) $c->id)>{{ $c->codigo }} — {{ $c->descricao }}</option>
          @endforeach
        </select>
      </label>
      <label>Quantidade a fabricar
        <input type="number" name="componentes[{{ $i }}][quantidade]" min="1" max="100000" required value="{{ $l['quantidade'] ?? 1 }}" data-rotulo="Quantidade a fabricar">
      </label>
      <label>Prioridade
        <select name="componentes[{{ $i }}][prioridade]" required data-ferr-prioridade data-rotulo="Prioridade">
          <option value="">Escolha…</option>
          @foreach ($ferr['prioridades'] as $n => $ocupada)
            <option value="{{ $n }}" @selected((int) ($l['prioridade'] ?? 0) === $n)>{{ $n }}{{ $ocupada ? ' — em uso ('.$ocupada.')' : '' }}</option>
          @endforeach
        </select>
        <small class="erro" data-ferr-repetida style="display:none">Prioridade já escolhida em outro componente desta SS.</small>
      </label>
    </div>
  </div>
</div>
