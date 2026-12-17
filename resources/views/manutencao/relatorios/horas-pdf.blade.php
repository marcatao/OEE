{{-- Relatório de horas em PDF (pedido do usuário em 17/12/2026): página só para imprimir/salvar em PDF (A4 deitado), com o
     cabeçalho da Alumbra, a data de geração, os filtros usados, os cards e a tabela. Abre já pedindo a impressão. --}}
@use('App\Services\Manutencao\HorasManutencao')
<!DOCTYPE html>
<html lang="pt-BR" data-tema="claro">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Apontamentos de horas {{ $de->format('d-m-Y') }} a {{ $ate->format('d-m-Y') }} — {{ config('oee.nome') }}</title>
  <link rel="stylesheet" href="{{ asset('oee/css/portal.css') }}">
</head>
<body class="rel-pdf">
  <div class="rel-pdf-acoes nao-imprimir">
    <button class="botao" type="button" data-imprimir>@include('layouts.partials.icone', ['nome' => 'imprimir']) Salvar como PDF</button>
    <span class="suave">Na janela de impressão, escolha <strong>Salvar como PDF</strong> como destino.</span>
  </div>
  <main class="rel-pdf-folha">
    <header class="rel-pdf-cabecalho">
      <img src="{{ asset('oee/img/alumbra-logo.svg') }}" alt="Alumbra" class="rel-pdf-logo">
      <div>
        <h1>Apontamentos de horas da manutenção</h1>
        <p>Período: {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}</p>
      </div>
      <p class="rel-pdf-gerado">Gerado em {{ $gerado->format('d/m/Y') }} às {{ $gerado->format('H:i') }}<br>por {{ auth()->user()?->nome }}</p>
    </header>

    <p class="rel-pdf-filtros"><strong>Filtros:</strong>
      @foreach ($filtrosTexto as $rotulo => $valor){{ $rotulo }}: {{ $valor }}@unless ($loop->last) · @endunless @endforeach</p>

    <div class="rel-pdf-cards">
      <div><span>Hora normal</span><strong>{{ HorasManutencao::hhmm($totalNormais) }}</strong></div>
      <div><span>Hora extra</span><strong>{{ HorasManutencao::hhmm($totalExtras) }}</strong></div>
      <div><span>Total (décimo)</span><strong>{{ HorasManutencao::decimal($totalNormais + $totalExtras) }} h</strong></div>
      <div><span>Apontamentos</span><strong>{{ $linhas->count() }}</strong></div>
    </div>

    <table class="rel-pdf-tabela">
      <thead><tr><th>Cód. OS</th><th>Data</th><th>Área executante</th><th>Máquina</th><th>Tipo OS</th><th>Início</th><th>Fim</th><th class="num">Normal</th><th class="num">Extra</th><th class="num">Décimo</th>
        <th>Funcionário</th><th>Lançado por</th><th>CC</th><th>Descrição</th></tr></thead>
      <tbody>
      @forelse ($linhas as $a)
        @php($os = $a->ordemServico)
        <tr>
          <td>{{ $os->numeroFormatado() }}</td>
          <td>{{ $a->inicio->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') }}</td>
          <td>{{ $os->areaExecutante?->nome ?? '—' }}@if (count($unidades) > 1) <small>({{ config('oee.unidades')[$os->unidade] ?? $os->unidade }})</small>@endif</td>
          <td>@include('manutencao._maquina', ['maquina' => $os->maquina, 'ferramenta' => $os->ferramentaMolde ?? $os->ferramenta, 'itemTi' => $os->itemTi, 'ativoManutencao' => $os->ativoManutencao, 'local' => $os->local])</td>
          <td>{{ $os->rotuloTipo() }}</td>
          <td>{{ $a->inicio->setTimezone(config('oee.fuso_exibicao'))->format('H:i') }}</td>
          <td>{{ $a->fim->setTimezone(config('oee.fuso_exibicao'))->format('H:i') }}</td>
          <td class="num">{{ HorasManutencao::hhmm($a->minutos_normais) }}</td>
          <td class="num">{{ HorasManutencao::hhmm($a->minutos_extras) }}</td>
          <td class="num">{{ HorasManutencao::decimal((int) $a->minutos_normais + (int) $a->minutos_extras) }}</td>
          <td>{{ $a->mantenedor?->nome }}</td>
          <td>{{ $a->criadoPor?->nome }}</td>
          <td>{{ $os->centro_custo }}</td>
          <td>{{ $a->descricao }}</td>
        </tr>
      @empty
        <tr><td colspan="14">Nenhum apontamento no período.</td></tr>
      @endforelse
      </tbody>
      <tfoot><tr><th colspan="7">Total</th><th class="num">{{ HorasManutencao::hhmm($totalNormais) }}</th><th class="num">{{ HorasManutencao::hhmm($totalExtras) }}</th>
        <th class="num">{{ HorasManutencao::decimal($totalNormais + $totalExtras) }}</th><th colspan="4"></th></tr></tfoot>
    </table>
  </main>
  <script>
    document.querySelectorAll('[data-imprimir]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
    window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
  </script>
</body>
</html>
