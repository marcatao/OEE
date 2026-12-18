@extends('layouts.portal')

@section('titulo', 'Apontamentos em tempo real')

@section('conteudo')
{{-- Apontamentos em tempo real (18/12/2026, prévia aprovada): selo "Ao vivo", abas de unidade, filtros, 4 cards e a
     tabela "Colaboradores em atividade". A área [data-tr-area] atualiza a cada 30 s (?parcial=1); o cronômetro corre no
     navegador (public/oee/js/tempo-real.js). Regra: App\Services\Manutencao\ApontamentosTempoReal. --}}
<div class="tr-topo">
  <div>
    <p class="tr-modulo">Gestão de Manutenção</p>
    <div class="tr-titulo">
      <h1>Apontamentos em Tempo Real</h1>
      <span class="tr-ao-vivo" data-tr-ao-vivo><span class="tr-ponto" aria-hidden="true"></span>Ao vivo • <span data-tr-ao-vivo-n>{{ $ao_vivo }}</span> apontando agora</span>
    </div>
  </div>
  <div class="tr-topo-dir">
    @if (count($unidades) > 1)
      <nav class="painel-abas tr-abas" aria-label="Unidade">
        @foreach ($unidades as $un)
          <a href="{{ route('os.tempo-real', ['unidade' => $un]) }}" @class(['ativo' => $un === $unidade]) @if ($un === $unidade) aria-current="page" @endif>{{ config('oee.unidades')[$un] ?? $un }}@if ($un === $padrao) <small>(padrão)</small>@endif</a>
        @endforeach
      </nav>
    @endif
    @if ($unidade !== $padrao)
      <form method="post" action="{{ route('os.tempo-real.padrao') }}">@csrf<input type="hidden" name="unidade" value="{{ $unidade }}">
        <button class="botao pequeno secundario" type="submit">Usar como padrão</button></form>
    @endif
  </div>
</div>

<form method="get" action="{{ route('os.tempo-real') }}" class="cartao tr-filtros">
  <input type="hidden" name="unidade" value="{{ $unidade }}">
  <label>Colaborador
    <select name="colaborador" data-busca>
      <option value="">Todos os colaboradores</option>
      @foreach ($colaboradores as $m)
        <option value="{{ $m->id }}" @selected((int) $filtros['colaborador'] === (int) $m->id)>{{ $m->nomeExibicao() }}</option>
      @endforeach
    </select>
  </label>
  <label>OS <input type="search" name="os" value="{{ $filtros['os'] }}" placeholder="Ex: 000145" inputmode="numeric"></label>
  <label>Data inicial <input type="date" name="de" value="{{ $filtros['de'] ?? $hoje }}"></label>
  <label>Data final <input type="date" name="ate" value="{{ $filtros['ate'] ?? $hoje }}"></label>
  <button class="botao" type="submit">Filtrar</button>
  <a class="botao secundario tr-limpar" href="{{ route('os.tempo-real', ['unidade' => $unidade]) }}">Limpar</a>
</form>

<div data-tr-area data-url="{{ request()->fullUrlWithQuery(['parcial' => 1]) }}">
  @include('manutencao.tempo-real._conteudo')
</div>
<script src="{{ asset('oee/js/tempo-real.js') }}?v={{ @filemtime(public_path('oee/js/tempo-real.js')) }}" defer></script>
@endsection
