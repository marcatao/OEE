{{-- Pessoa clicável (04/12/2026; listas de OS e SS): foto, nome e o setor embaixo; o clique abre um cartão com mais
     detalhes (popover do navegador, sem JavaScript). Parâmetros: $usuario (ou null), $id (único na página) e opcional
     $mini (só a foto e o primeiro nome, para listas de mantenedores). --}}
@if ($usuario ?? null)
  @php
    $setor = $usuario->departamento ?: ($usuario->setor ?: $usuario->centroCustoTexto());
    $email = $usuario->email_contato ?: $usuario->email;
  @endphp
  <button type="button" @class(['pessoa', 'pessoa-mini' => $mini ?? false]) popovertarget="{{ $id }}" data-pessoa
          title="Ver detalhes de {{ $usuario->nome }}">
    @include('partials.avatar', ['usuario' => $usuario])
    <span class="pessoa-texto">
      <span class="pessoa-nome">{{ ($mini ?? false) ? \Illuminate\Support\Str::before(trim($usuario->nome).' ', ' ') : $usuario->nome }}</span>
      @if (! ($mini ?? false) && $setor)<small class="suave">{{ $setor }}</small>@endif
    </span>
  </button>
  <div id="{{ $id }}" popover class="pessoa-cartao" role="dialog" aria-label="{{ $usuario->nome }}">
    <div class="pessoa-cartao-topo">
      @include('partials.avatar', ['usuario' => $usuario, 'classe' => 'grande'])
      <div>
        <strong>{{ $usuario->nome }}</strong>
        @if ($usuario->cargo)<span>{{ $usuario->cargo }}</span>@endif
        @if ($setor)<small class="suave">{{ $setor }}</small>@endif
      </div>
      <button type="button" class="pessoa-fechar" popovertarget="{{ $id }}" popovertargetaction="hide" aria-label="Fechar">×</button>
    </div>
    <dl>
      @if ($email)<dt>E-mail</dt><dd><a href="mailto:{{ $email }}">{{ $email }}</a></dd>@endif
      @if ($usuario->celular)<dt>Celular</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $usuario->celular) }}">{{ $usuario->celular }}</a></dd>@endif
      @if ($usuario->matricula)<dt>Matrícula</dt><dd>{{ $usuario->matricula }}</dd>@endif
      @if ($usuario->centroCustoTexto() && $usuario->centroCustoTexto() !== $setor)<dt>Centro de custo</dt><dd>{{ $usuario->centroCustoTexto() }}</dd>@endif
      @if ($usuario->gerente_nome)<dt>Gestor</dt><dd>{{ $usuario->gerente_nome }}</dd>@endif
    </dl>
  </div>
@else
  <span class="suave">—</span>
@endif
