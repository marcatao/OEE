@extends('layouts.portal')

@section('titulo', 'Consumo do estoque por centro de custo')

{{-- Relatório de consumo (14/12/2026): na tela, filtros + "Imprimir / salvar em PDF"; no papel (A4), só o relatório, com o
     mesmo CSS de impressão do "Horas por setor" (.relatorio-setores). Consumo = saídas por OS − devoluções, pelo CC da OS. --}}
@section('conteudo')
@php($moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'))
<div class="relatorio-setores">
<section class="cartao">
  <div class="impressao-cabecalho so-impressao" aria-hidden="true">
    <strong>{{ config('oee.nome') }} — Consumo do estoque por centro de custo</strong>
    <span>Período: {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}{{ $unidade !== '' ? ' · '.(config('oee.unidades')[$unidade] ?? $unidade) : '' }}</span>
    <span>Impresso em {{ now(config('oee.fuso_exibicao'))->format('d/m/Y H:i') }}</span>
  </div>
  <p class="trilha nao-imprimir">Tecnologia › <a href="{{ route('estoque.index') }}">Estoque</a></p>
  <h1>Consumo do estoque por centro de custo</h1>
  <p class="suave">Saídas por OS menos as devoluções, de {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}, pelo centro de custo da OS.
    Valor = quantidade × valor unitário do produto no dia da saída. Do maior para o menor gasto.</p>

  <form method="get" class="filtros nao-imprimir">
    <label>De <input type="date" name="de" value="{{ $de->format('Y-m-d') }}"></label>
    <label>Até <input type="date" name="ate" value="{{ $ate->format('Y-m-d') }}"></label>
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade"><option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <button class="botao secundario" type="submit">Ver</button>
    <button class="botao" type="button" onclick="window.print()">@include('layouts.partials.icone', ['nome' => 'imprimir']) Imprimir / salvar em PDF</button>
  </form>

  @if ($dados['centros'] === [])
    <p class="suave">Nenhum consumo do estoque por OS neste período.</p>
  @else
    <table class="tabela estoque-consumo">
      <thead><tr><th>Centro de custo</th><th class="num">Quantidade</th><th class="num">Valor gasto</th></tr></thead>
      @foreach ($dados['centros'] as $c)
        <tbody class="estoque-consumo-cc">
          <tr class="estoque-consumo-total">
            <td><strong>{{ $c['codigo'] !== '' ? $c['codigo'] : 'Sem centro de custo' }}</strong>@if ($c['descricao']) — {{ $c['descricao'] }}@endif</td>
            <td class="num"><strong>{{ $c['quantidade'] }}</strong></td>
            <td class="num"><strong>{{ $moeda($c['valor']) }}</strong></td>
          </tr>
          @foreach ($c['produtos'] as $p)
            <tr class="estoque-consumo-produto"><td>{{ $p['produto'] }}</td><td class="num">{{ $p['quantidade'] }}</td><td class="num">{{ $moeda($p['valor']) }}</td></tr>
          @endforeach
        </tbody>
      @endforeach
      <tfoot><tr><th>Total</th><th class="num">{{ $dados['quantidade'] }}</th><th class="num">{{ $moeda($dados['valor']) }}</th></tr></tfoot>
    </table>
  @endif
</section>
</div>
@endsection
