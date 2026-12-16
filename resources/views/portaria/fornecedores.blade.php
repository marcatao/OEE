@extends('layouts.portal')

@section('titulo', 'Fornecedores das notas')

@php
  $cnpjFmt = fn ($c) => \App\Http\Controllers\Portaria\FornecedoresController::cnpj((string) $c);
  $dialogo = fn ($c) => 'fornecedor-'.$c;
  $acoes = ['corrigir_nome' => 'Correção do nome', 'recorrigir_nome' => 'Nova correção do nome'];
@endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <h1>Fornecedores das notas fiscais</h1>
  <p class="suave">O fornecedor de cada nota vem do <strong>CNPJ da chave da NF-e</strong>, que nunca muda. Aqui o Administrador de
    Tecnologia corrige o <strong>nome</strong> sem precisar dar entrada numa nota: sempre com o motivo, registrado no histórico.
    As notas já gravadas continuam com o nome da época; só as próximas saem com o nome corrigido.</p>

  @if ($errors->hasAny(['notas', 'cnpj']))<p class="aviso erro" role="alert">{{ $errors->first('notas') ?: $errors->first('cnpj') }}</p>@endif

  <form method="get" action="{{ route('portaria.fornecedores') }}" class="filtros" novalidate>
    <label class="portaria-busca">Busca <input type="search" name="busca" value="{{ $busca }}" maxlength="50" placeholder="Nome ou CNPJ (o CNPJ completo acha também os que só estão nas notas antigas)"></label>
    <label>Situação
      <select name="situacao">
        <option value="todos" @selected($situacao === 'todos')>Todos</option>
        <option value="pendentes" @selected($situacao === 'pendentes')>Nome não confirmado</option>
        <option value="confirmados" @selected($situacao === 'confirmados')>Nome confirmado</option>
      </select></label>
    <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'filtro']) Filtrar</button>
  </form>

  @if ($fornecedores->isEmpty() && ! $soNoHistorico)
    <p class="suave">Nenhum fornecedor encontrado.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Fornecedores das notas fiscais">
    <table class="tabela">
      <thead><tr><th>CNPJ</th><th>Nome</th><th>Situação do nome</th><th>Notas</th><th><span class="visualmente-oculto">Ação</span></th></tr></thead>
      <tbody>
      @if ($soNoHistorico)
        <tr>
          <td><code>{{ $cnpjFmt($soNoHistorico['cnpj']) }}</code></td>
          <td>{{ $soNoHistorico['nome'] }}</td>
          <td><span class="etiqueta sug-alerta">Só nas notas antigas</span></td>
          <td>{{ $notas[$soNoHistorico['cnpj']]['total'] ?? 0 }}</td>
          <td><button type="button" class="botao pequeno secundario" data-abrir-dialogo="{{ $dialogo($soNoHistorico['cnpj']) }}">Corrigir nome</button></td>
        </tr>
      @endif
      @foreach ($fornecedores as $f)
        <tr>
          <td><code>{{ $cnpjFmt($f->cnpj) }}</code></td>
          <td>{{ $f->nome }}</td>
          <td>
            @if ($f->nome_confirmado_em)
              <span class="etiqueta sug-ok">Confirmado</span> <small class="suave">@dataHora($f->nome_confirmado_em)</small>
            @elseif ($f->confirmado())
              <span class="etiqueta sug-ok">Confirmado</span> <small class="suave">digitado no cadastro</small>
            @else
              <span class="etiqueta sug-alerta">Não confirmado</span> <small class="suave">nome das notas antigas</small>
            @endif
          </td>
          <td>{{ $notas[$f->cnpj]['total'] ?? 0 }}@if (! empty($notas[$f->cnpj]['ultima']))<br><small class="suave">última @dataHora($notas[$f->cnpj]['ultima'])</small>@endif</td>
          <td><button type="button" class="botao pequeno secundario" data-abrir-dialogo="{{ $dialogo($f->cnpj) }}">Corrigir nome</button></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    {{ $fornecedores->links('partials.paginacao') }}
  @endif
</section>

{{-- Janelas de correção (uma por fornecedor da página). --}}
@foreach (collect($fornecedores->items())->map(fn ($f) => ['cnpj' => $f->cnpj, 'nome' => $f->nome, 'id' => (int) $f->id])->when($soNoHistorico, fn ($c) => $c->prepend($soNoHistorico + ['id' => null])) as $f)
  <dialog class="dialogo" id="{{ $dialogo($f['cnpj']) }}">
    <form method="post" action="{{ route('portaria.fornecedores.corrigir') }}">@csrf
      <h2>Corrigir nome do fornecedor</h2>
      <input type="hidden" name="cnpj" value="{{ $f['cnpj'] }}">
      <p>CNPJ <code>{{ $cnpjFmt($f['cnpj']) }}</code> <small class="suave">(não muda)</small><br>
        Nome atual: <strong>{{ $f['nome'] }}</strong></p>
      <label>Nome correto <input name="nome" required maxlength="50" value="{{ $f['nome'] }}" autocomplete="off"></label>
      <label>Motivo da correção <input name="motivo" required maxlength="150" placeholder="Ex.: razão social conforme a NF-e" autocomplete="off"></label>
      @if ($f['id'] && ! empty($historico[$f['id']]))
        <details class="portaria-fornecedor-historico">
          <summary>Histórico de correções ({{ count($historico[$f['id']]) }})</summary>
          <ul tabindex="0" role="region" aria-label="Histórico de correções do nome">
            @foreach ($historico[$f['id']] as $e)
              <li><small class="suave">@dataHora($e->em) · {{ $e->nome ?? '—' }} · {{ $acoes[$e->acao] ?? $e->acao }}</small><br>{{ $e->detalhe }}</li>
            @endforeach
          </ul>
        </details>
      @endif
      <div class="acoes"><button class="botao" type="submit">Salvar nome</button><button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
    </form>
  </dialog>
@endforeach
@endsection
