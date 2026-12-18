@extends('layouts.portal')

@section('titulo', 'Sugestões de descrição')

@section('conteudo')
{{-- Máquina e local opcionais (10/12/2026): sem os dois = sugestão geral da unidade; com máquina ou local, a sugestão só
     aparece na SS quando essa máquina ou esse local é escolhido. Cada linha só lista os da unidade escolhida nela. --}}
@php
  $campoMaquina = function ($registro, string $form) use ($maquinas) {
      return view('manutencao.cadastros._sugestao-opcoes', ['nome' => 'maquina_id', 'form' => $form, 'atual' => $registro->maquina_id,
          'vazio' => '— nenhuma (geral) —', 'rotulo' => 'Máquina', 'busca' => 'Buscar máquina por código ou nome…',
          'opcoes' => $maquinas->map(fn ($m) => ['id' => (int) $m->id, 'unidade' => $m->unidade, 'texto' => $m->codigo.' — '.$m->nome])
              ->when($registro->maquina && ! $maquinas->contains('id', $registro->maquina_id), fn ($c) => $c->push(['id' => (int) $registro->maquina_id,
                  'unidade' => $registro->maquina->unidade, 'texto' => $registro->maquina->codigo.' — '.$registro->maquina->nome.' (atual)']))]);
  };
  $campoLocal = function ($registro, string $form) use ($locais) {
      return view('manutencao.cadastros._sugestao-opcoes', ['nome' => 'local_id', 'form' => $form, 'atual' => $registro->local_id,
          'vazio' => '— nenhum (geral) —', 'rotulo' => 'Local', 'busca' => 'Buscar local por código ou nome…',
          'opcoes' => $locais->map(fn ($l) => ['id' => (int) $l->id, 'unidade' => $l->unidade, 'texto' => $l->rotulo()])
              ->when($registro->local && ! $locais->contains('id', $registro->local_id), fn ($c) => $c->push(['id' => (int) $registro->local_id,
                  'unidade' => $registro->local->unidade, 'texto' => $registro->local->rotulo().' (atual)']))]);
  };
@endphp
<section class="cartao">
  <p class="trilha">Ordens de serviço › Cadastros</p>
  <h1>Sugestões de descrição</h1>
  @include('partials.unidade-do-menu', ['rota' => 'os.cadastros.sugestoes'])
  <p class="suave">Textos prontos que aparecem como botões no título ao abrir uma solicitação de serviço (ex.: "Vazamento de óleo",
    "Motor não liga"), só depois de escolher a unidade e só os daquela unidade (e de "Todas"). Sem máquina e sem local, a
    sugestão é geral da unidade; com máquina ou local, ela aparece primeiro quando essa máquina ou esse local é escolhido.</p>
  @include('manutencao._erros')
  <div class="rolagem" tabindex="0" role="region" aria-label="Sugestões de descrição">
  <table class="tabela tabela-form tabela-sugestoes">
    <thead><tr><th>Unidade</th><th>Texto</th><th>Máquina</th><th>Local</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    @foreach ($sugestoes as $s)
      <tr data-sugestao-linha>
        <td>@include('partials.campo-unidade', ['registro' => $s, 'semRotulo' => true, 'form' => 'sug-'.$s->id])</td>
        <td><input form="sug-{{ $s->id }}" name="texto" required maxlength="200" value="{{ $s->texto }}" aria-label="Texto" style="width:100%"></td>
        <td>{!! $campoMaquina($s, 'sug-'.$s->id) !!}</td>
        <td>{!! $campoLocal($s, 'sug-'.$s->id) !!}</td>
        <td><select form="sug-{{ $s->id }}" name="ativo" aria-label="Situação"><option value="1" @selected($s->ativo)>Ativa</option><option value="0" @selected(! $s->ativo)>Inativa</option></select></td>
        <td><form id="sug-{{ $s->id }}" method="post" action="{{ route('os.cadastros.sugestoes.update', $s) }}">@csrf @method('put')<button class="botao pequeno" type="submit">Salvar</button></form></td>
      </tr>
    @endforeach
      <tr data-sugestao-linha>
        <td>@include('partials.campo-unidade', ['registro' => $nova, 'semRotulo' => true, 'form' => 'sug-nova'])</td>
        <td><input form="sug-nova" name="texto" required maxlength="200" placeholder="Nova sugestão" aria-label="Texto" style="width:100%"></td>
        <td>{!! $campoMaquina($nova, 'sug-nova') !!}</td>
        <td>{!! $campoLocal($nova, 'sug-nova') !!}</td>
        <td><input form="sug-nova" type="hidden" name="ativo" value="1">Ativa</td>
        <td><form id="sug-nova" method="post" action="{{ route('os.cadastros.sugestoes.store') }}">@csrf<button class="botao pequeno" type="submit">Incluir</button></form></td>
      </tr>
    </tbody>
  </table>
  </div>
</section>
<script>
  // Cada linha: máquina e local só da unidade escolhida nela (e os de "Todas"); "Todas" mostra todos.
  document.querySelectorAll('[data-sugestao-linha]').forEach(function (linha) {
    var unidade = linha.querySelector('select[name="unidade"]');
    var listas = Array.prototype.slice.call(linha.querySelectorAll('select[data-por-unidade]')).map(function (sel) {
      return { sel: sel, todas: Array.prototype.slice.call(sel.options).filter(function (o) { return o.value !== ''; }) };
    });
    function aplicar() {
      var un = unidade ? unidade.value : '';
      listas.forEach(function (l) {
        var atual = l.sel.value;
        l.todas.forEach(function (o) { if (o.parentNode) o.remove(); });
        var cabem = l.todas.filter(function (o) { return un === 'ambos' || o.dataset.unidade === un || o.dataset.unidade === 'ambos'; });
        cabem.forEach(function (o) { l.sel.add(o); });
        l.sel.value = cabem.some(function (o) { return o.value === atual; }) ? atual : '';
        l.sel.dispatchEvent(new Event('change'));
      });
    }
    if (unidade) unidade.addEventListener('change', aplicar);
    aplicar();
  });
</script>
@endsection
