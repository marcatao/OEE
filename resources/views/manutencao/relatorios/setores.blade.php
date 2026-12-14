@extends('layouts.portal')

@section('titulo', 'Horas por setor')

@use('App\Services\Manutencao\HorasManutencao')
@use('App\Services\Manutencao\RelatorioHorasManutencao')

@section('conteudo')
@php($nomesUnidades = config('oee.unidades'))
@php($pct = fn (?float $v) => $v === null ? '—' : number_format($v * 100, 1, ',', '.').'%')
{{-- Impressão (CSS @media print, classe .relatorio-setores): sem menu, filtros, botões e campos; texto preto; a
     justificativa sai numa linha própria abaixo de cada setor e um setor nunca é quebrado entre páginas. --}}
<div class="relatorio-setores">
<section class="cartao">
  <div class="impressao-cabecalho so-impressao" aria-hidden="true">
    <strong>{{ config('oee.nome') }} — Horas por setor</strong>
    <span>Mês: {{ $mes->translatedFormat('F/Y') }}</span>
    <span>Impresso em <span data-impresso-em>{{ now(HorasManutencao::fuso())->format('d/m/Y H:i') }}</span></span>
  </div>
  <p class="trilha nao-imprimir">Ordens de serviço › Relatórios</p>
  <h1>Horas por setor — {{ $mes->translatedFormat('F/Y') }}@if ($unidade !== '') — {{ config('oee.unidades')[$unidade] ?? $unidade }}@endif</h1>
  <p class="suave">Horas apontadas por setor (centro de custo da OS) × média mensal dos {{ RelatorioHorasManutencao::MESES_MEDIA }} meses anteriores.
    Diferença de {{ RelatorioHorasManutencao::LIMITE_INCOMUM * 100 }}% ou mais = <span class="incomum">Incomum</span> (justifique); abaixo = <span class="aceitavel">Aceitável</span>.</p>
  @include('manutencao._erros')
  <form method="get" class="filtros nao-imprimir">
    <label>Mês <input type="month" name="mes" value="{{ $mes->format('Y-m') }}"></label>
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade">
          <option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <button class="botao secundario" type="submit">Ver</button>
    <button class="botao secundario" type="button" onclick="window.print()">Imprimir</button>
    <a class="botao secundario" href="{{ route('os.relatorios.setores.planilha', array_filter(['mes' => $mes->format('Y-m'), 'unidade' => $unidade])) }}">Exportar planilha</a>
  </form>

  @if ($porUnidade->isEmpty())
    <p class="suave">Nenhuma hora apontada neste mês nem nos anteriores.</p>
  @else
    <h2>Resumo por unidade</h2>
    <div class="rolagem">
    <table class="tabela">
      <thead><tr><th>Unidade</th><th class="num">Horas no mês</th><th class="num">Média mensal</th><th class="num">Diferença</th><th class="num">Setores incomuns</th></tr></thead>
      <tbody>
      @foreach ($resumo as $unidade => $r)
        <tr>
          <td><a href="#unidade-{{ $unidade }}"><span class="etiqueta unidade-{{ $unidade }}">{{ $nomesUnidades[$unidade] ?? $unidade }}</span></a></td>
          <td class="num">{{ HorasManutencao::hhmm($r['minutos']) }}</td>
          <td class="num">{{ HorasManutencao::hhmm($r['media']) }}</td>
          <td class="num">{{ $pct($r['diferenca']) }}</td>
          <td class="num {{ $r['incomuns'] > 0 ? 'incomum' : 'aceitavel' }}">{{ $r['incomuns'] }}</td>
        </tr>
      @endforeach
      </tbody>
      <tfoot><tr><th>Total</th><th class="num">{{ HorasManutencao::hhmm($total['minutos']) }}</th><th class="num">{{ HorasManutencao::hhmm($total['media']) }}</th>
        <th class="num">{{ $pct($total['diferenca']) }}</th><th class="num">{{ $total['incomuns'] }}</th></tr></tfoot>
    </table>
    </div>

    @foreach ($porUnidade as $unidade => $ls)
      <div class="relatorio-unidade">
      <h2 id="unidade-{{ $unidade }}" style="margin-top:1.5rem"><span class="etiqueta unidade-{{ $unidade }}">{{ $nomesUnidades[$unidade] ?? $unidade }}</span></h2>
      <div class="rolagem">
      <table class="tabela tabela-setores">
        <thead><tr><th>Setor (centro de custo)</th><th class="num">Horas no mês</th><th class="num">Média mensal</th><th class="num">Diferença</th><th>Situação</th><th class="col-justificativa">Justificativa</th></tr></thead>
        @foreach ($ls as $l)
          @php($chave = $l['unidade'].'|'.$l['centro_custo'])
          @php($texto = trim((string) ($justificativas[$chave]->texto ?? '')))
          {{-- Um <tbody> por setor: a linha do setor e a da justificativa (impressão) ficam juntas na mesma página. --}}
          <tbody class="setor-bloco">
          <tr>
            <td>{{ $l['centro_custo'] ?: 'Sem centro de custo' }}@if (isset($centros[$l['centro_custo']]))<br><small class="suave">{{ $centros[$l['centro_custo']]->descricao() }}</small>@endif</td>
            <td class="num">{{ HorasManutencao::hhmm($l['minutos']) }}</td>
            <td class="num">{{ HorasManutencao::hhmm($l['media']) }}</td>
            <td class="num">{{ $pct($l['diferenca']) }}</td>
            <td class="{{ $l['incomum'] ? 'incomum' : 'aceitavel' }}">{{ $l['incomum'] ? 'Incomum' : 'Aceitável' }}</td>
            <td class="col-justificativa">
              <form method="post" action="{{ route('os.relatorios.justificar') }}" class="os-acoes" style="margin:0">
                @csrf
                <input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}">
                <input type="hidden" name="unidade" value="{{ $l['unidade'] }}">
                <input type="hidden" name="centro_custo" value="{{ $l['centro_custo'] }}">
                <input name="texto" maxlength="1000" value="{{ $texto }}" placeholder="{{ $l['incomum'] ? 'Justifique a diferença' : 'opcional' }}" aria-label="Justificativa" @if ($l['incomum']) required @endif>
                <button class="botao pequeno secundario" type="submit">Salvar</button>
              </form>
            </td>
          </tr>
          <tr class="so-impressao linha-justificativa"><td colspan="5"><strong>Justificativa:</strong> {{ $texto !== '' ? $texto : '—' }}</td></tr>
          </tbody>
        @endforeach
        <tfoot><tr><th>Subtotal {{ $nomesUnidades[$unidade] ?? $unidade }}</th><th class="num">{{ HorasManutencao::hhmm($resumo[$unidade]['minutos']) }}</th>
          <th class="num">{{ HorasManutencao::hhmm($resumo[$unidade]['media']) }}</th>
          <th class="num">{{ $pct($resumo[$unidade]['diferenca']) }}</th><th></th><th class="col-justificativa"></th></tr></tfoot>
      </table>
      </div>
      </div>
    @endforeach
  @endif
</section>

<section class="cartao relatorio-aproveitamento">
  <h2>Total apontado × total disponível</h2>
  @php($aprovPorUnidade = collect($aproveitamento)->groupBy(fn ($l) => $l['mantenedor']->unidade)->sortBy(fn ($l, $u) => array_search($u, array_keys($nomesUnidades), true)))
  @forelse ($aprovPorUnidade as $unidade => $ls)
    <div class="relatorio-unidade">
    <h3 style="margin-top:1rem"><span class="etiqueta unidade-{{ $unidade }}">{{ $nomesUnidades[$unidade] ?? $unidade }}</span></h3>
    @include('manutencao._aproveitamento', ['aproveitamento' => $ls->values()->all()])
    </div>
  @empty
    @include('manutencao._aproveitamento', ['aproveitamento' => []])
  @endforelse
</section>
</div>
<script>
  // A data/hora do cabeçalho da impressão é a do momento em que se imprime.
  window.addEventListener('beforeprint', function () {
    var el = document.querySelector('[data-impresso-em]');
    if (!el) return;
    var d = new Date(), z = function (n) { return String(n).padStart(2, '0'); };
    el.textContent = z(d.getDate()) + '/' + z(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + z(d.getHours()) + ':' + z(d.getMinutes());
  });
</script>
@endsection
