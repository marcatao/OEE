@extends('layouts.portal')

@section('titulo', 'Plantas e linhas')

{{-- Planta (unidade de negócio, ex.: MATRIZ) → Edificação (Galpão 01, Prédio administrativo…; 09/12/2026) → Linha → Máquina.
     Linha sem edificação continua só na planta (as que já existiam). --}}
@section('conteudo')
<section class="cartao">
  <p class="trilha">Administração</p>
  <h1>Plantas e linhas</h1>
  @include('partials.unidade-do-menu', ['rota' => 'admin.estrutura'])
  <p class="suave">Organização da fábrica: cada máquina fica numa linha, cada linha numa edificação e cada edificação numa planta.</p>
  @if ($errors->any())<p class="aviso erro" role="alert">{{ $errors->first() }}</p>@endif

  <div class="grade duas">
    <form method="post" action="{{ route('admin.estrutura.plantas.store') }}" class="cartao" style="box-shadow:none">
      @csrf
      <h3>Nova planta</h3>
      <p class="suave">A unidade de negócio (ex.: MATRIZ).</p>
      <div class="campos">
        <label>Código <input name="codigo" required maxlength="20" placeholder="Ex.: MATRIZ"></label>
        <label>Nome <input name="nome" required maxlength="120" placeholder="Ex.: Planta Matriz"></label>
        @include('partials.campo-unidade', ['registro' => new \App\Models\Planta])
      </div>
      <div class="acoes" style="margin-top:1rem"><button class="botao" type="submit">Adicionar planta</button></div>
    </form>

    <form method="post" action="{{ route('admin.estrutura.edificacoes.store') }}" class="cartao" style="box-shadow:none">
      @csrf
      <h3>Nova edificação</h3>
      <p class="suave">Um prédio ou galpão da planta (ex.: Galpão 01, Prédio administrativo).</p>
      <div class="campos">
        <label>Planta
          <select name="planta_id" required @disabled($plantas->isEmpty())>
            @foreach ($plantas->where('ativo', true) as $planta)
              <option value="{{ $planta->id }}">{{ $planta->nome }}</option>
            @endforeach
          </select>
        </label>
        <label>Código <input name="codigo" required maxlength="20" placeholder="Ex.: G01"></label>
        <label>Nome <input name="nome" required maxlength="120" placeholder="Ex.: Galpão 01"></label>
        @include('partials.campo-unidade', ['registro' => new \App\Models\Edificacao])
      </div>
      <div class="acoes" style="margin-top:1rem"><button class="botao" type="submit" @disabled($plantas->isEmpty())>Adicionar edificação</button></div>
    </form>

    <form method="post" action="{{ route('admin.estrutura.linhas.store') }}" class="cartao" style="box-shadow:none" data-nova-linha>
      @csrf
      <h3>Nova linha</h3>
      <p class="suave">Onde as máquinas ficam, dentro de uma edificação.</p>
      <div class="campos">
        <label>Planta
          <select name="planta_id" required @disabled($plantas->isEmpty()) data-linha-planta>
            @foreach ($plantas->where('ativo', true) as $planta)
              <option value="{{ $planta->id }}">{{ $planta->nome }}</option>
            @endforeach
          </select>
        </label>
        <label>Edificação
          <select name="edificacao_id" data-linha-edificacao>
            <option value="">Sem edificação</option>
            @foreach ($plantas->where('ativo', true) as $planta)
              @foreach ($planta->edificacoes->where('ativo', true) as $ed)
                <option value="{{ $ed->id }}" data-planta="{{ $planta->id }}">{{ $ed->nome }}</option>
              @endforeach
            @endforeach
          </select>
        </label>
        <label>Código <input name="codigo" required maxlength="20" placeholder="Ex.: L1"></label>
        <label>Nome <input name="nome" required maxlength="120" placeholder="Ex.: Linha 1"></label>
        @include('partials.campo-unidade', ['registro' => new \App\Models\Linha])
      </div>
      <div class="acoes" style="margin-top:1rem"><button class="botao" type="submit" @disabled($plantas->isEmpty())>Adicionar linha</button></div>
    </form>
  </div>
</section>

{{-- Lista hierárquica e recolhível (14/12/2026): Planta → Edificação → Linhas; cada nível com "Editar" (janela). --}}
@php
  $dialogo = fn (string $id) => 'editar-'.$id;
@endphp
@if ($plantas->isEmpty())
  <section class="cartao vazio">
    @include('layouts.partials.icone', ['nome' => 'estrutura'])
    <p>Nenhuma planta cadastrada ainda. Comece pela planta, depois as edificações e as linhas.</p>
  </section>
@else
<section class="cartao">
  <h2>Estrutura cadastrada</h2>
  <p class="suave">Clique numa planta ou edificação para abrir; "Editar" muda o nome, a unidade e a situação.</p>
  @foreach ($plantas as $planta)
    @php
      $grupos = $planta->edificacoes->map(fn ($ed) => ['edificacao' => $ed, 'linhas' => $planta->linhas->where('edificacao_id', $ed->id)]);
      $soltas = $planta->linhas->filter(fn ($l) => ! $l->edificacao_id || ! $planta->edificacoes->contains('id', (int) $l->edificacao_id));
      if ($soltas->isNotEmpty()) { $grupos->push(['edificacao' => null, 'linhas' => $soltas]); }
    @endphp
    <details class="arvore-no arvore-planta" @if ($loop->first) open @endif>
      <summary>
        <span class="arvore-titulo"><code>{{ $planta->codigo }}</code> <strong>{{ $planta->nome }}</strong>
          <span class="etiqueta unidade-{{ $planta->unidade }}">{{ $planta->rotuloUnidade() }}</span>@unless ($planta->ativo)<span class="etiqueta os-cancelada">inativa</span>@endunless</span>
        <small class="suave">{{ $planta->edificacoes->count() }} edificação(ões) · {{ $planta->linhas->count() }} linha(s) · {{ $planta->linhas->sum('maquinas_count') }} máquina(s)</small>
        <button type="button" class="botao pequeno secundario" data-abrir-dialogo="{{ $dialogo('planta-'.$planta->id) }}">Editar</button>
      </summary>
      @foreach ($grupos as $g)
        @php($ed = $g['edificacao'])
        <details class="arvore-no arvore-edificacao" open>
          <summary>
            <span class="arvore-titulo">@if ($ed)<code>{{ $ed->codigo }}</code> <strong>{{ $ed->nome }}</strong>
              <span class="etiqueta unidade-{{ $ed->unidade }}">{{ $ed->rotuloUnidade() }}</span>@unless ($ed->ativo)<span class="etiqueta os-cancelada">inativa</span>@endunless
              @else<strong>Linhas sem edificação</strong>@endif</span>
            <small class="suave">{{ $g['linhas']->count() }} linha(s) · {{ $g['linhas']->sum('maquinas_count') }} máquina(s)</small>
            @if ($ed)<button type="button" class="botao pequeno secundario" data-abrir-dialogo="{{ $dialogo('edificacao-'.$ed->id) }}">Editar</button>@endif
          </summary>
          <ul class="arvore-linhas">
            @forelse ($g['linhas'] as $linha)
              <li>
                <span class="arvore-titulo"><code>{{ $linha->codigo }}</code> {{ $linha->nome }}
                  <span class="etiqueta unidade-{{ $linha->unidade }}">{{ $linha->rotuloUnidade() }}</span>@unless ($linha->ativo)<span class="etiqueta os-cancelada">inativa</span>@endunless</span>
                <small class="suave">{{ $linha->maquinas_count }} máquina(s)</small>
                <button type="button" class="botao pequeno secundario" data-abrir-dialogo="{{ $dialogo('linha-'.$linha->id) }}">Editar</button>
              </li>
            @empty
              <li class="suave">Nenhuma linha {{ $ed ? 'nesta edificação' : 'nesta planta' }}.</li>
            @endforelse
          </ul>
        </details>
      @endforeach
      @if ($grupos->isEmpty())<p class="suave arvore-vazio">Nenhuma edificação nem linha nesta planta.</p>@endif
    </details>
  @endforeach
</section>

{{-- Janelas de edição (uma por registro). --}}
@foreach ($plantas as $planta)
  <dialog class="dialogo" id="{{ $dialogo('planta-'.$planta->id) }}">
    <form method="post" action="{{ route('admin.estrutura.plantas.update', $planta) }}">@csrf @method('put')
      <h2>Planta <code>{{ $planta->codigo }}</code></h2>
      <label>Nome <input name="nome" required maxlength="120" value="{{ $planta->nome }}"></label>
      @include('partials.campo-unidade', ['registro' => $planta])
      <label>Situação <select name="ativo"><option value="1" @selected($planta->ativo)>Ativa</option><option value="0" @selected(! $planta->ativo)>Inativa</option></select></label>
      <div class="acoes"><button class="botao" type="submit">Salvar</button><button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
    </form>
  </dialog>
  @foreach ($planta->edificacoes as $ed)
    <dialog class="dialogo" id="{{ $dialogo('edificacao-'.$ed->id) }}">
      <form method="post" action="{{ route('admin.estrutura.edificacoes.update', $ed) }}">@csrf @method('put')
        <h2>Edificação <code>{{ $ed->codigo }}</code> <small class="suave">{{ $planta->nome }}</small></h2>
        <label>Nome <input name="nome" required maxlength="120" value="{{ $ed->nome }}"></label>
        @include('partials.campo-unidade', ['registro' => $ed])
        <label>Situação <select name="ativo"><option value="1" @selected($ed->ativo)>Ativa</option><option value="0" @selected(! $ed->ativo)>Inativa</option></select></label>
        <div class="acoes"><button class="botao" type="submit">Salvar</button><button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
      </form>
    </dialog>
  @endforeach
  @foreach ($planta->linhas as $linha)
    <dialog class="dialogo" id="{{ $dialogo('linha-'.$linha->id) }}">
      <form method="post" action="{{ route('admin.estrutura.linhas.update', $linha) }}">@csrf @method('put')
        <h2>Linha <code>{{ $linha->codigo }}</code> <small class="suave">{{ $planta->nome }}</small></h2>
        <label>Nome <input name="nome" required maxlength="120" value="{{ $linha->nome }}"></label>
        <label>Edificação
          <select name="edificacao_id">
            <option value="">Sem edificação</option>
            @foreach ($planta->edificacoes as $opcao)
              @if ($opcao->ativo || (int) $opcao->id === (int) $linha->edificacao_id)
                <option value="{{ $opcao->id }}" @selected((int) $opcao->id === (int) $linha->edificacao_id)>{{ $opcao->nome }}{{ $opcao->ativo ? '' : ' (inativa)' }}</option>
              @endif
            @endforeach
          </select></label>
        @include('partials.campo-unidade', ['registro' => $linha])
        <label>Situação <select name="ativo"><option value="1" @selected($linha->ativo)>Ativa</option><option value="0" @selected(! $linha->ativo)>Inativa</option></select></label>
        <div class="acoes"><button class="botao" type="submit">Salvar</button><button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
      </form>
    </dialog>
  @endforeach
@endforeach
@endif

<script>
  // Nova linha: só as edificações da planta escolhida.
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-nova-linha]');
    if (!form) return;
    var planta = form.querySelector('[data-linha-planta]'), edificacao = form.querySelector('[data-linha-edificacao]');
    var todas = Array.prototype.slice.call(edificacao.options).filter(function (o) { return o.value !== ''; });
    function aplicar() {
      todas.forEach(function (o) { if (o.parentNode) o.remove(); });
      todas.filter(function (o) { return o.dataset.planta === planta.value; }).forEach(function (o) { edificacao.add(o); });
      if (!Array.prototype.some.call(edificacao.options, function (o) { return o.selected && o.value; })) edificacao.value = '';
    }
    planta.addEventListener('change', aplicar);
    aplicar();
  });
</script>
@endsection
