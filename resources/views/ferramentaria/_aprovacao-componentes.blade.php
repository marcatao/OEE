{{-- 1ª aprovação da SS da Ferramentaria (Gestor de Projetos; pedido do usuário em 17/12/2026): passo "Componentes", vários
     por SS. Cada um: componente do cadastro (unidade Ferramentaria), imagem (1, até 20 MB), quantidade a fabricar e
     prioridade 1–50 única no sistema (as ocupadas aparecem como "N — em uso" e podem ser escolhidas: o novo fica nela e o
     que estava nela e os seguidos descem 1, ao aprovar). Regra única: App\Services\Ferramentaria\ComponentesFerramentaria.
     Variáveis: $ferr (componentes, prioridades). Dentro do <form> da revisão (multipart). --}}
@php($linhasAntigas = old('componentes', [['componente_id' => '', 'quantidade' => 1, 'prioridade' => '']]))
@php($primeiraLivre = collect($ferr['prioridades'])->search(fn ($v) => $v === null) ?: '')
<fieldset class="ss-etapa ferr-aprovacao" id="ferr-componentes" data-ferr-componentes>
  <legend><span class="ss-passo">C</span> Componentes</legend>
  <p class="suave ss-ajuda">Inclua os componentes a fabricar. A prioridade vai de 1 (mais prioritária) a 50 e é única no sistema:
    escolher uma <strong>em uso</strong> coloca este componente nela e desce 1 o que estava nela e os seguintes.</p>
  @if ($ferr['componentes']->isEmpty())
    <p class="aviso">Nenhum componente ativo da Ferramentaria cadastrado (Ferramentaria › Componentes).</p>
  @endif
  <div class="ferr-linhas" data-ferr-linhas>
    @foreach ($linhasAntigas as $i => $l)
      @include('ferramentaria._aprovacao-componente-linha', ['i' => $i, 'l' => $l])
    @endforeach
  </div>
  <template data-ferr-modelo>@include('ferramentaria._aprovacao-componente-linha', ['i' => '__I__', 'l' => ['componente_id' => '', 'quantidade' => 1, 'prioridade' => '']])</template>
  <button type="button" class="botao secundario" data-ferr-incluir>@include('layouts.partials.icone', ['nome' => 'mais']) Adicionar componente</button>
</fieldset>
<script>
  (function () {
    var caixa = document.querySelector('[data-ferr-componentes]');
    if (!caixa) return;
    var lista = caixa.querySelector('[data-ferr-linhas]'), modelo = caixa.querySelector('[data-ferr-modelo]');
    var proximo = lista.children.length;
    function renumerar() {
      Array.prototype.forEach.call(lista.children, function (linha, n) {
        var t = linha.querySelector('[data-ferr-numero]');
        if (t) t.textContent = 'Componente ' + (n + 1);
        var r = linha.querySelector('[data-ferr-remover]');
        if (r) r.style.display = lista.children.length < 2 ? 'none' : ''; // .botao tem display próprio (o hidden não vale)
      });
      // Prioridade já escolhida em outra linha desta SS: avisa (o servidor recusa repetida).
      var usadas = {};
      lista.querySelectorAll('select[data-ferr-prioridade]').forEach(function (s) {
        var aviso = s.parentNode.querySelector('[data-ferr-repetida]');
        var rep = s.value && usadas[s.value];
        if (s.value) usadas[s.value] = true;
        if (aviso) aviso.style.display = rep ? '' : 'none';
      });
    }
    caixa.querySelector('[data-ferr-incluir]').addEventListener('click', function () {
      var html = modelo.innerHTML.replace(/__I__/g, String(proximo++));
      var div = document.createElement('div');
      div.innerHTML = html.trim();
      var linha = div.firstElementChild;
      lista.appendChild(linha);
      if (window.OeeComponentes && window.OeeComponentes.iniciar) window.OeeComponentes.iniciar(linha);
      renumerar();
    });
    lista.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ferr-remover]');
      if (!b) return;
      b.closest('[data-ferr-linha]').remove();
      renumerar();
    });
    lista.addEventListener('change', function (e) {
      if (e.target.matches('select[data-ferr-prioridade]')) renumerar();
      // Prévia da imagem escolhida.
      if (e.target.matches('input[type=file]')) {
        var previa = e.target.closest('[data-ferr-linha]').querySelector('[data-ferr-previa]');
        var arq = e.target.files && e.target.files[0];
        if (previa) {
          previa.textContent = '';
          if (arq && /^image\//.test(arq.type)) {
            var img = document.createElement('img');
            img.alt = 'Prévia da imagem'; img.src = URL.createObjectURL(arq);
            previa.appendChild(img);
          } else { previa.textContent = 'Sem imagem'; }
        }
      }
    });
    renumerar();
  })();
</script>
