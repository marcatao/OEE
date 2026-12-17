{{-- Imagem do componente (aprovações da SS da Ferramentaria; 17/12/2026): "Escolher arquivo", "Tirar print" (captura da
     tela com recorte) ou colar com Ctrl+V — public/oee/js/imagem-componente.js. Variáveis: $nome (name do input),
     $atual (URL da imagem que o componente já tem, opcional). --}}
<div class="ferr-img-zona" data-imagem-componente tabindex="0" role="group" aria-label="Imagem do componente: escolha um arquivo, tire um print ou cole com Ctrl+V">
  <span class="ferr-previa" data-ferr-previa>@if (! empty($atual))<img src="{{ $atual }}" alt="Imagem atual do componente" loading="lazy">@else Sem imagem @endif</span>
  <div class="ferr-img-acoes">
    <label class="botao secundario pequeno ferr-img-arquivo">@include('layouts.partials.icone', ['nome' => 'mais']) Escolher arquivo
      <input type="file" name="{{ $nome }}" accept="image/*" data-imagem-arquivo aria-label="Escolher a imagem do componente"></label>
    <button type="button" class="botao secundario pequeno" data-tirar-print>@include('layouts.partials.icone', ['nome' => 'camera']) Tirar print</button>
    <small class="suave">ou clique aqui e cole com Ctrl+V · até 20 MB</small>
    <small class="erro" data-imagem-aviso aria-live="polite"></small>
  </div>
</div>
