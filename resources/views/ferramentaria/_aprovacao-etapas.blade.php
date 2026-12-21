{{-- 2ª aprovação da SS da Ferramentaria (Gestor da Ferramentaria; pedidos do usuário em 17/12/2026): um card RESUMIDO por
     componente (imagem, nome, prioridade, peças e o roteiro); clicar abre para EDITAR (componente, imagem — arquivo, print
     ou Ctrl+V —, quantidade, prioridade, remover) e montar o ROTEIRO (marcar as etapas ativas e arrastar para ordenar;
     padrão = ordem do cadastro). "Adicionar componente" inclui outro. Ao aprovar vira OS e cada componente ganha 1 lote
     com todas as peças na 1ª etapa do roteiro. Regra única: ComponentesFerramentaria. Variáveis: $ferr (itens, etapas,
     componentes, prioridades). --}}
<script src="{{ asset('oee/js/imagem-componente.js') }}?v={{ @filemtime(public_path('oee/js/imagem-componente.js')) }}" defer></script>
<fieldset class="ss-etapa ferr-aprovacao" id="ferr-etapas" data-ferr-segunda>
  <legend><span class="ss-passo">E</span> Componentes e roteiro</legend>
  <p class="suave ss-ajuda">Clique num componente para editar e montar o roteiro: marque as etapas e arraste para mudar a ordem
    (o padrão é a ordem do cadastro). A prioridade vai de 1 a 50 e é única no sistema: escolher uma <strong>em uso</strong> desce 1 o que estava nela e os seguintes.</p>
  @if ($ferr['etapas']->isEmpty())
    <p class="aviso erro">Nenhuma etapa ativa (Ferramentaria › Etapas).</p>
  @endif
  @error('itens')<p class="erro">{{ $message }}</p>@enderror
  <div class="ferr-cards2">
    @foreach ($ferr['itens'] as $item)
      @php($chave = (string) $item->id)
      @php($l = (array) old('itens.'.$chave, []))
      @php($marcadas = array_map('intval', (array) old('etapas.'.$chave, [])))
      @php($comErro = $errors->has('etapas.'.$chave) || collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'itens.'.$chave.'.')))
      <details class="ferr-card2" data-ferr-card @if ($loop->first || $comErro) open @endif>
        <summary class="ferr-card2-resumo">
          @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="" class="ferr-miniatura" loading="lazy">
          @else<span class="ferr-miniatura ferr-sem-imagem">sem imagem</span>@endif
          <span class="ferr-card2-texto">
            <strong>{{ $item->nome() }}</strong> @if ((int) $item->prioridade > 0)<span class="etiqueta">P{{ $item->prioridade }}</span>@else<span class="etiqueta texto-alerta">sem prioridade</span>@endif <span class="etiqueta">{{ $item->quantidade }} pç</span>
            <small class="suave" data-ferr-card-roteiro>Roteiro: —</small>
          </span>
          <span class="ferr-card2-abrir" aria-hidden="true">editar</span>
        </summary>
        <div class="ferr-card2-corpo">
          <div class="ferr-linha-imagem">
            @include('ferramentaria._imagem-componente', ['nome' => 'itens['.$chave.'][imagem]', 'atual' => $item->imagem_caminho ? route('ferramentaria.componentes.imagem', $item->id) : null])
          </div>
          <div class="ferr-card2-campos">
            <div class="campos ss-campos alinhar-topo">
              <label class="largo-2">Componente
                <select name="itens[{{ $chave }}][componente_id]" required data-busca="Buscar componente por código ou descrição…" data-rotulo="Componente">
                  @unless ($ferr['componentes']->contains('id', (int) $item->componente_id))<option value="{{ $item->componente_id }}" selected>{{ $item->componente?->codigo }} — {{ $item->nome() }}</option>@endunless
                  @foreach ($ferr['componentes'] as $c)
                    <option value="{{ $c->id }}" @selected((int) ($l['componente_id'] ?? $item->componente_id) === (int) $c->id)>{{ $c->codigo }} — {{ $c->descricao }}</option>
                  @endforeach
                </select>
              </label>
              <label>Quantidade
                <input type="number" name="itens[{{ $chave }}][quantidade]" min="1" max="100000" required value="{{ $l['quantidade'] ?? $item->quantidade }}" data-rotulo="Quantidade">
              </label>
              <label>Prioridade
                <select name="itens[{{ $chave }}][prioridade]" required data-ferr-prioridade data-rotulo="Prioridade">
                  <option value="">Escolha…</option>
                  @foreach ($ferr['prioridades'] as $n => $ocupada)
                    <option value="{{ $n }}" @selected((int) ($l['prioridade'] ?? $item->prioridade) === $n)>{{ $n }}{{ (int) $item->prioridade === $n && $n > 0 ? ' — este' : ($ocupada ? ' — em uso ('.$ocupada.')' : '') }}</option>
                  @endforeach
                </select>
                <small class="erro" data-ferr-repetida style="display:none">Prioridade já escolhida em outro componente desta SS.</small>
              </label>
            </div>
            <label class="ferr-remover-comp"><input type="checkbox" name="itens[{{ $chave }}][remover]" value="1" @checked(! empty($l['remover']))> Remover este componente da SS</label>
            @include('ferramentaria._roteiro-ordenavel', ['chave' => $chave, 'marcadas' => $marcadas])
          </div>
        </div>
      </details>
    @endforeach
  </div>
  <div class="ferr-linhas" data-ferr-linhas>
    @foreach ((array) old('novos', []) as $i => $l)
      @include('ferramentaria._aprovacao-componente-linha', ['i' => $i, 'l' => $l, 'campo' => 'novos', 'comRoteiro' => true, 'marcadasNovo' => array_map('intval', (array) old('etapas.novo-'.$i, []))])
    @endforeach
  </div>
  <template data-ferr-modelo>@include('ferramentaria._aprovacao-componente-linha', ['i' => '__I__', 'l' => ['componente_id' => '', 'quantidade' => 1, 'prioridade' => ''], 'campo' => 'novos', 'comRoteiro' => true])</template>
  <button type="button" class="botao secundario" data-ferr-incluir>@include('layouts.partials.icone', ['nome' => 'mais']) Adicionar componente</button>
</fieldset>
<script>
  (function () {
    var caixa = document.querySelector('[data-ferr-segunda]');
    if (!caixa) return;
    var lista = caixa.querySelector('[data-ferr-linhas]'), modelo = caixa.querySelector('[data-ferr-modelo]');
    var proximo = 1000 + lista.children.length;

    // Prioridade repetida entre os componentes desta SS: avisa (o servidor recusa).
    function conferirPrioridades() {
      var usadas = {};
      caixa.querySelectorAll('select[data-ferr-prioridade]').forEach(function (s) {
        var fora = s.closest('[data-ferr-card]') && s.closest('[data-ferr-card]').querySelector('input[name$="[remover]"]:checked');
        var aviso = s.parentNode.querySelector('[data-ferr-repetida]');
        var rep = !fora && s.value && usadas[s.value];
        if (!fora && s.value) usadas[s.value] = true;
        if (aviso) aviso.style.display = rep ? '' : 'none';
      });
    }
    function renumerarNovos() {
      Array.prototype.forEach.call(lista.children, function (linha, n) {
        var t = linha.querySelector('[data-ferr-numero]');
        if (t) t.textContent = 'Componente novo ' + (n + 1);
        var r = linha.querySelector('[data-ferr-remover]');
        if (r) r.hidden = false;
      });
    }

    // Roteiro: números na ordem da tela, só as marcadas arrastam, resumo no card.
    function atualizarRoteiro(rot) {
      var n = 0, nomes = [];
      rot.querySelectorAll('[data-etapa]').forEach(function (li) {
        var marcada = li.querySelector('input[type=checkbox]').checked;
        li.classList.toggle('marcada', marcada);
        li.draggable = marcada;
        li.querySelector('[data-num]').textContent = marcada ? String(++n) : '';
        if (marcada) nomes.push(li.querySelector('[data-nome]').textContent.trim());
      });
      var card = rot.closest('[data-ferr-card]');
      var resumo = card && card.querySelector('[data-ferr-card-roteiro]');
      if (resumo) resumo.textContent = 'Roteiro: ' + (nomes.length ? nomes.join(' → ') : 'nenhuma etapa marcada');
    }
    function marcadas(listaRot) { return Array.prototype.filter.call(listaRot.children, function (li) { return li.querySelector('input').checked; }); }
    function reposicionar(li) {
      var listaRot = li.parentNode, cad = parseInt(li.dataset.cadastro, 10), marcada = li.querySelector('input').checked;
      li.remove();
      var irmaos = Array.prototype.slice.call(listaRot.children);
      var antes = null;
      if (marcada) {
        // Entra entre as marcadas pela ordem do cadastro (depois das que vêm antes dela no cadastro).
        var ms = irmaos.filter(function (x) { return x.querySelector('input').checked; });
        antes = ms.filter(function (x) { return parseInt(x.dataset.cadastro, 10) > cad; })[0] || irmaos.filter(function (x) { return !x.querySelector('input').checked; })[0] || null;
      } else {
        antes = irmaos.filter(function (x) { return !x.querySelector('input').checked && parseInt(x.dataset.cadastro, 10) > cad; })[0] || null;
      }
      listaRot.insertBefore(li, antes);
    }
    caixa.addEventListener('change', function (e) {
      if (e.target.matches('[data-etapa] input[type=checkbox]')) {
        var li = e.target.closest('[data-etapa]');
        reposicionar(li);
        atualizarRoteiro(li.closest('[data-roteiro]'));
        e.target.focus();
      }
      if (e.target.matches('select[data-ferr-prioridade], input[name$="[remover]"]')) conferirPrioridades();
      if (e.target.matches('input[name$="[remover]"]')) e.target.closest('[data-ferr-card]').classList.toggle('ferr-card2-removido', e.target.checked);
    });
    caixa.addEventListener('click', function (e) {
      var b = e.target.closest('[data-subir], [data-descer]');
      if (b) {
        var li = b.closest('[data-etapa]'), listaRot = li.parentNode;
        if (!li.querySelector('input').checked) return;
        var ms = marcadas(listaRot), i = ms.indexOf(li);
        if (b.hasAttribute('data-subir') && i > 0) listaRot.insertBefore(li, ms[i - 1]);
        if (b.hasAttribute('data-descer') && i < ms.length - 1) listaRot.insertBefore(li, ms[i + 1].nextSibling);
        atualizarRoteiro(li.closest('[data-roteiro]'));
        b.focus();
        return;
      }
      var r = e.target.closest('[data-ferr-remover]');
      if (r) { r.closest('[data-ferr-linha]').remove(); renumerarNovos(); conferirPrioridades(); }
    });
    // Arrastar (só entre as marcadas).
    var arrastando = null;
    caixa.addEventListener('dragstart', function (e) {
      var li = e.target.closest && e.target.closest('[data-etapa].marcada');
      if (!li) return;
      arrastando = li;
      li.classList.add('arrastando');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', ''); } catch (x) { /* navegadores antigos */ }
    });
    caixa.addEventListener('dragover', function (e) {
      if (!arrastando) return;
      var alvo = e.target.closest && e.target.closest('[data-etapa].marcada');
      if (!alvo || alvo === arrastando || alvo.parentNode !== arrastando.parentNode) return;
      e.preventDefault();
      var r = alvo.getBoundingClientRect();
      alvo.parentNode.insertBefore(arrastando, e.clientY > r.top + r.height / 2 ? alvo.nextSibling : alvo);
    });
    caixa.addEventListener('dragend', function () {
      if (!arrastando) return;
      arrastando.classList.remove('arrastando');
      atualizarRoteiro(arrastando.closest('[data-roteiro]'));
      arrastando = null;
    });

    caixa.querySelector('[data-ferr-incluir]').addEventListener('click', function () {
      var div = document.createElement('div');
      div.innerHTML = modelo.innerHTML.replace(/__I__/g, String(proximo++)).trim();
      var linha = div.firstElementChild;
      lista.appendChild(linha);
      if (window.OeeComponentes && window.OeeComponentes.iniciar) window.OeeComponentes.iniciar(linha);
      linha.querySelectorAll('[data-roteiro]').forEach(atualizarRoteiro);
      renumerarNovos();
    });
    caixa.querySelectorAll('[data-roteiro]').forEach(atualizarRoteiro);
    renumerarNovos();
    conferirPrioridades();
  })();
</script>
