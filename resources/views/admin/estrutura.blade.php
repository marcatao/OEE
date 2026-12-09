@extends('layouts.portal')

@section('titulo', 'Plantas e linhas')

{{-- Planta (unidade de negócio, ex.: MATRIZ) → Edificação (Galpão 01, Prédio administrativo…; 09/12/2026) → Linha → Máquina.
     Linha sem edificação continua só na planta (as que já existiam). --}}
@section('conteudo')
<section class="cartao">
  <p class="trilha">Administração</p>
  <h1>Plantas e linhas</h1>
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

@forelse ($plantas as $planta)
  <section class="cartao">
    <form method="post" action="{{ route('admin.estrutura.plantas.update', $planta) }}" class="filtros" style="margin:0">
      @csrf @method('put')
      <label><span>Planta <code>{{ $planta->codigo }}</code></span><input name="nome" required maxlength="120" value="{{ $planta->nome }}"></label>
      @include('partials.campo-unidade', ['registro' => $planta])
      <label>Situação
        <select name="ativo"><option value="1" @selected($planta->ativo)>Ativa</option><option value="0" @selected(! $planta->ativo)>Inativa</option></select>
      </label>
      <button class="botao secundario" type="submit">Salvar planta</button>
    </form>

    @php
      $grupos = $planta->edificacoes->map(fn ($ed) => ['edificacao' => $ed, 'linhas' => $planta->linhas->where('edificacao_id', $ed->id)]);
      $soltas = $planta->linhas->filter(fn ($l) => ! $l->edificacao_id || ! $planta->edificacoes->contains('id', (int) $l->edificacao_id));
      if ($soltas->isNotEmpty() || $grupos->isEmpty()) { $grupos->push(['edificacao' => null, 'linhas' => $soltas]); }
    @endphp
    @foreach ($grupos as $g)
      @php($ed = $g['edificacao'])
      <div class="estrutura-edificacao">
        @if ($ed)
          <form method="post" action="{{ route('admin.estrutura.edificacoes.update', $ed) }}" class="filtros" style="margin:0">
            @csrf @method('put')
            <label><span>Edificação <code>{{ $ed->codigo }}</code></span><input name="nome" required maxlength="120" value="{{ $ed->nome }}" aria-label="Nome da edificação"></label>
            @include('partials.campo-unidade', ['registro' => $ed])
            <label>Situação
              <select name="ativo"><option value="1" @selected($ed->ativo)>Ativa</option><option value="0" @selected(! $ed->ativo)>Inativa</option></select>
            </label>
            <button class="botao secundario" type="submit">Salvar edificação</button>
          </form>
        @else
          <h3 class="estrutura-sem-edificacao">{{ $planta->edificacoes->isEmpty() ? 'Linhas da planta' : 'Linhas sem edificação' }}
            @if ($planta->edificacoes->isNotEmpty())<small class="suave">escolha a edificação de cada linha e salve</small>@endif</h3>
        @endif

        <div class="rolagem" style="margin-top:.75rem">
        <table class="tabela tabela-form">
          <thead><tr><th>Código</th><th>Linha</th><th>Edificação</th><th>Unidade</th><th class="num">Máquinas</th><th>Situação</th><th></th></tr></thead>
          <tbody>
          @forelse ($g['linhas'] as $linha)
            <tr>
              <td><code>{{ $linha->codigo }}</code>
                <form method="post" action="{{ route('admin.estrutura.linhas.update', $linha) }}" id="linha-{{ $linha->id }}" hidden>
                  @csrf @method('put')
                </form>
              </td>
              <td style="min-width:14rem"><input name="nome" required maxlength="120" value="{{ $linha->nome }}" aria-label="Nome da linha" form="linha-{{ $linha->id }}"></td>
              <td><select name="edificacao_id" aria-label="Edificação da linha" form="linha-{{ $linha->id }}">
                <option value="">Sem edificação</option>
                @foreach ($planta->edificacoes as $opcao)
                  @if ($opcao->ativo || (int) $opcao->id === (int) $linha->edificacao_id)
                    <option value="{{ $opcao->id }}" @selected((int) $opcao->id === (int) $linha->edificacao_id)>{{ $opcao->nome }}{{ $opcao->ativo ? '' : ' (inativa)' }}</option>
                  @endif
                @endforeach
              </select></td>
              <td>@include('partials.campo-unidade', ['registro' => $linha, 'form' => 'linha-'.$linha->id, 'semRotulo' => true])</td>
              <td class="num">{{ $linha->maquinas_count }}</td>
              <td><select name="ativo" aria-label="Situação da linha" form="linha-{{ $linha->id }}"><option value="1" @selected($linha->ativo)>Ativa</option><option value="0" @selected(! $linha->ativo)>Inativa</option></select></td>
              <td class="acoes-linha"><button class="botao secundario pequeno" type="submit" form="linha-{{ $linha->id }}">Salvar</button></td>
            </tr>
          @empty
            <tr><td colspan="7" class="suave">{{ $ed ? 'Nenhuma linha nesta edificação.' : 'Nenhuma linha nesta planta.' }}</td></tr>
          @endforelse
          </tbody>
        </table>
        </div>
      </div>
    @endforeach
  </section>
@empty
  <section class="cartao vazio">
    @include('layouts.partials.icone', ['nome' => 'estrutura'])
    <p>Nenhuma planta cadastrada ainda. Comece pela planta, depois as edificações e as linhas.</p>
  </section>
@endforelse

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
