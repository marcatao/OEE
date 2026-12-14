@extends('layouts.portal')

@section('titulo', 'Igualdade salarial')

@section('conteudo')
{{-- Igualdade salarial (pedido do usuário em 14/12/2026): o PDF do Relatório de Transparência e Igualdade Salarial do
     site aberto dentro do portal, sem sair da intranet. IgualdadeSalarialController::PDF. --}}
<div class="igualdade">
  <section class="cartao igualdade-topo" aria-labelledby="igualdade-titulo">
    <span class="igualdade-icone" aria-hidden="true">@include('layouts.partials.icone', ['nome' => 'balanca'])</span>
    <div class="igualdade-texto">
      <h1 id="igualdade-titulo">Relatório de Transparência e Igualdade Salarial</h1>
      <p class="suave">Relatório de mulheres e homens publicado pela Alumbra, como pede a Lei nº 14.611/2023. Ele é
        atualizado a cada semestre com os dados enviados ao Ministério do Trabalho e Emprego.</p>
    </div>
    <div class="igualdade-acoes">
      <a class="botao" href="{{ $pdf }}" target="_blank" rel="noopener">Abrir em tela cheia</a>
      <a class="botao secundario" href="{{ $pdf }}" download>Baixar PDF</a>
    </div>
  </section>

  <section class="cartao igualdade-leitor" aria-label="Relatório em PDF">
    <iframe src="{{ $pdf }}#view=FitH" title="Relatório de Transparência e Igualdade Salarial (PDF)" loading="lazy"></iframe>
    <p class="suave igualdade-celular">No celular o PDF pode não aparecer aqui: use <a href="{{ $pdf }}" target="_blank" rel="noopener">Abrir em tela cheia</a>.</p>
  </section>
</div>
@endsection
