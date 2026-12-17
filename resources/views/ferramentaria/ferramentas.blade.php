@extends('layouts.portal')

@section('titulo', 'Ferramentas / moldes')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ferramentaria</p>
  <div class="titulo-com-acao">
    <h1>Ferramentas / moldes</h1>
    @if ($podeCadastrar)<a class="botao" href="{{ route('ferramentaria.ferramentas.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Nova ferramenta/molde</a>@endif
  </div>
  <p class="suave">Ferramentas e moldes da Ferramentaria: aparecem no <strong>"Ferramenta / molde"</strong> da solicitação de serviço (SS)
    e no painel. Só o Administrador de Ferramentaria inclui e edita; desativar tira da lista da SS (nada é excluído).</p>

  <div class="os-totais">
    <a href="{{ route('ferramentaria.ferramentas', array_filter(['busca' => $busca])) }}" @class(['ativo' => $situacao === 'ativos'])>Ativos <strong>{{ $totais['ativos'] }}</strong></a>
    <a href="{{ route('ferramentaria.ferramentas', ['situacao' => 'inativos'] + array_filter(['busca' => $busca])) }}" @class(['ativo' => $situacao === 'inativos'])>Inativos <strong>{{ $totais['inativos'] }}</strong></a>
    <a href="{{ route('ferramentaria.ferramentas', ['situacao' => 'todos'] + array_filter(['busca' => $busca])) }}" @class(['ativo' => $situacao === 'todos'])>Todos <strong>{{ $totais['ativos'] + $totais['inativos'] }}</strong></a>
  </div>

  <form method="get" class="filtros">
    <label>Buscar <input name="busca" value="{{ $busca }}" placeholder="Código, descrição ou observação"></label>
    <label>Situação
      <select name="situacao" data-filtro-auto>
        @foreach (\App\Http\Controllers\Ferramentaria\FerramentaMoldeController::SITUACOES as $valor => $rotulo)<option value="{{ $valor }}" @selected($situacao === $valor)>{{ $rotulo }}</option>@endforeach
      </select></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($busca !== '' || $situacao !== 'ativos')<a href="{{ route('ferramentaria.ferramentas') }}">Limpar</a>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de ferramentas e moldes">
  <table class="tabela" data-ordenavel>
    <thead><tr><th>Código</th><th>Descrição</th><th>Observação</th><th>Unidade</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    @forelse ($ferramentas as $f)
      <tr @class(['suave' => ! $f->ativo])>
        <td><strong>{{ $f->codigo }}</strong></td>
        <td>{{ $f->descricao }}</td>
        <td>{{ \Illuminate\Support\Str::limit((string) $f->observacao, 80) ?: '—' }}</td>
        <td><span class="etiqueta unidade-{{ $f->unidade }}">{{ $f->rotuloUnidade() }}</span></td>
        <td><span @class(['etiqueta', 'sinc-sucesso' => $f->ativo])>{{ $f->ativo ? 'Ativo' : 'Inativo' }}</span></td>
        <td class="acoes-linha"><a class="botao pequeno secundario" href="{{ $podeCadastrar ? route('ferramentaria.ferramentas.edit', $f) : '#' }}" @unless ($podeCadastrar) hidden @endunless>Editar</a></td>
      </tr>
    @empty
      <tr><td colspan="6" class="suave">Nenhuma ferramenta/molde encontrada.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $ferramentas->links('partials.paginacao') }}
</section>
@endsection
