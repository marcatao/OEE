@extends('layouts.portal')

@section('titulo', 'Empréstimos · Biblioteca')

@section('conteudo')
<div class="bib">
  @include('biblioteca._nav')
  <section class="cartao">
    <h1>Empréstimos</h1>
    <form method="get" class="filtros">
      <label>Livro, número ou leitor
        <input type="search" name="busca" value="{{ $busca }}" placeholder="Ex.: Maria, 0123, Liderança">
      </label>
      <label>Situação
        <select name="situacao">
          @foreach (['todos' => 'Todos', 'abertos' => 'Em aberto', 'atrasados' => 'Atrasados', 'devolvidos' => 'Devolvidos', 'com_multa' => 'Com multa'] as $v => $r)
            <option value="{{ $v }}" @selected($situacao === $v)>{{ $r }}</option>
          @endforeach
        </select>
      </label>
      <button class="botao" type="submit">Filtrar</button>
      @if ($busca !== '' || $situacao !== 'todos')<a class="botao secundario" href="{{ route('biblioteca.gestao.emprestimos') }}">Limpar</a>@endif
    </form>

    @if ($emprestimos->isEmpty())
      <div class="vazio">@include('layouts.partials.icone', ['nome' => 'historico'])<p>Nenhum empréstimo encontrado.</p></div>
    @else
      <div class="rolagem" tabindex="0" role="region" aria-label="Empréstimos da biblioteca">
        <table class="tabela">
          <thead><tr><th>Nº</th><th>Livro</th><th>Leitor</th><th>Saída</th><th>Previsto</th><th>Devolução</th><th class="num">Atraso</th><th class="num">Multa</th><th>Por</th></tr></thead>
          <tbody>
            @foreach ($emprestimos as $e)
              <tr>
                <td>{{ $e->livro->codigoFormatado() }}</td>
                <td class="quebra"><a href="{{ route('biblioteca.livro', $e->livro) }}">{{ $e->livro->titulo }}</a></td>
                <td>{{ $e->nomeLeitor() }}</td>
                <td>@dataHora($e->saida_em)</td>
                <td>{{ $e->devolucao_prevista->format('d/m/Y') }}@if ($e->prorrogacoes) <small class="suave">(prorr.)</small>@endif</td>
                <td>@if ($e->devolvido_em) @dataHora($e->devolvido_em) @else <span class="etiqueta bib-sit bib-sit-{{ $e->atrasado() ? 'atrasado' : 'emprestado' }}">{{ $e->atrasado() ? 'Atrasado' : 'Em aberto' }}</span> @endif</td>
                <td class="num">{{ $e->aberto() ? $e->diasDeAtraso() : $e->dias_atraso }}{{ $e->dias_abonados ? ' (−'.$e->dias_abonados.')' : '' }}</td>
                <td class="num">{{ (float) $e->multa > 0 ? 'R$ '.number_format((float) $e->multa, 2, ',', '.') : '—' }}</td>
                <td><small>{{ $e->emprestadoPor?->nome ?? $e->bibliotecaria ?? '—' }}</small></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      @include('partials.paginacao', ['paginator' => $emprestimos])
    @endif
  </section>
</div>
@endsection
