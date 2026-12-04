{{-- Abas de unidade das listas de OS e SS (04/12/2026, como a área do Painel): "Todas" + as do usuário; "Usar como
     padrão" grava a aba que abre primeiro (App\Support\UnidadePadraoTela).
     Parâmetros: $unidades, $atual ('todas' ou a unidade), $padrao (gravada ou null), $rota, $rotaPadrao e $manter
     (outros parâmetros do endereço, ex.: status). --}}
@php
  $opcoes = ['todas' => 'Todas'] + collect($unidades)->mapWithKeys(fn ($un) => [$un => config('oee.unidades')[$un] ?? $un])->all();
  $padraoEfetivo = $padrao ?? 'todas';
@endphp
@if (count($unidades) > 1)
  <div class="painel-areas lista-unidades">
    <nav class="painel-abas" aria-label="Unidade">
      @foreach ($opcoes as $un => $rotulo)
        <a href="{{ route($rota, ['unidade' => $un] + ($manter ?? [])) }}" @class(['ativo' => $un === $atual]) @if ($un === $atual) aria-current="page" @endif>{{ $rotulo }}@if ($un === $padraoEfetivo) <small>(padrão)</small>@endif</a>
      @endforeach
    </nav>
    @if ($atual !== $padraoEfetivo)
      <form method="post" action="{{ route($rotaPadrao) }}">@csrf<input type="hidden" name="unidade" value="{{ $atual }}">
        <button class="botao pequeno secundario" type="submit">Usar {{ $opcoes[$atual] ?? $atual }} como padrão</button></form>
    @endif
  </div>
@endif
