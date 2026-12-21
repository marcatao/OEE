{{-- Botão Suspender (pede o motivo) ou Reativar de uma API (`api:x`) ou endpoint (`rota:nome`). Parâmetros: chave, ativo, rotulo. --}}
@if ($ativo)
  <details class="api-suspender">
    <summary class="botao pequeno perigo">Suspender</summary>
    <form method="post" action="{{ route('admin.apis.situacao') }}" class="api-suspender-form">
      @csrf
      <input type="hidden" name="chave" value="{{ $chave }}"><input type="hidden" name="ativo" value="0">
      <label>Motivo (aparece para quem chamar)
        <input name="motivo" maxlength="300" required placeholder="ex.: manutenção no servidor"></label>
      <button class="botao pequeno perigo" type="submit" onclick="return confirm('Suspender {{ $rotulo }}? Quem usa recebe erro 503 na hora.')">Confirmar suspensão</button>
    </form>
  </details>
@else
  <form method="post" action="{{ route('admin.apis.situacao') }}" style="display:inline">
    @csrf
    <input type="hidden" name="chave" value="{{ $chave }}"><input type="hidden" name="ativo" value="1">
    <button class="botao pequeno" type="submit">Reativar</button>
  </form>
@endif
