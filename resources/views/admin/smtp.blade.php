@extends('layouts.portal')

@section('titulo', 'SMTP (e-mail)')

@section('conteudo')
@use('App\Models\SmtpConfiguracao', 'Smtp')
{{-- Segurança › SMTP (14/12/2026, só o Administrador de Tecnologia): servidor de e-mail do portal (App\Services\Email\ServidorSmtp).
     A senha nunca volta para a tela. --}}
<div class="webmaster">
  <section class="cartao wm-topo" aria-labelledby="smtp-titulo">
    <div class="wm-topo-linha">
      <div class="wm-topo-texto">
        <span class="wm-topo-icone">@include('layouts.partials.icone', ['nome' => 'envelope'])</span>
        <div>
          <p class="wm-topo-modulo">Segurança</p>
          <h1 id="smtp-titulo">Servidor de e-mail (SMTP)</h1>
          <p class="suave">Conta usada pelo portal para mandar e-mails: avisos de contato e currículo do site e as respostas aos clientes.</p>
        </div>
      </div>
      <div class="smtp-situacao">
        @if (! $c->exists)
          <span class="etiqueta wm-neutro">Não configurado</span>
        @elseif (! $c->ativo)
          <span class="etiqueta wm-alerta">Desligado</span>
        @elseif ($c->ultimo_teste_ok === true)
          <span class="etiqueta wm-ok">Funcionando</span>
        @elseif ($c->ultimo_teste_ok === false)
          <span class="etiqueta wm-erro">Último teste falhou</span>
        @else
          <span class="etiqueta wm-info">Gravado, sem teste</span>
        @endif
        @if ($c->ultimo_teste_em)<small class="suave">Teste @dataHora($c->ultimo_teste_em)</small>@endif
      </div>
    </div>
    @if ($c->ultimo_teste_ok === false && $c->ultimo_teste_erro)
      <p class="aviso erro wm-aviso-inline" role="status">@include('layouts.partials.icone', ['nome' => 'alerta']) <span>{{ $c->ultimo_teste_erro }}</span></p>
    @endif
  </section>

  <div class="wm-detalhe">
    <div class="wm-detalhe-principal">
      <section class="cartao" aria-labelledby="smtp-form-titulo">
        <h2 id="smtp-form-titulo">Configuração</h2>
        <form method="post" action="{{ route('admin.smtp.salvar') }}" class="smtp-form" autocomplete="off">
          @csrf @method('PUT')
          <fieldset>
            <legend>Servidor</legend>
            <div class="campos">
              <label class="smtp-host">Servidor (host)
                <input type="text" name="host" maxlength="150" required value="{{ old('host', $c->host) }}" placeholder="smtp.office365.com" spellcheck="false">
              </label>
              <label>Criptografia
                <select name="criptografia" required data-smtp-cripto>
                  @foreach (Smtp::CRIPTOGRAFIAS as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(old('criptografia', $c->criptografia) === $valor)>{{ $rotulo }}</option>
                  @endforeach
                </select>
              </label>
              <label>Porta
                <input type="number" name="porta" min="1" max="65535" required value="{{ old('porta', $c->porta) }}" data-smtp-porta>
              </label>
            </div>
          </fieldset>

          <fieldset>
            <legend>Autenticação</legend>
            <div class="campos">
              <label>Usuário
                <input type="text" name="usuario" maxlength="150" value="{{ old('usuario', $c->usuario) }}" placeholder="portal@alumbra.com.br" autocomplete="off" spellcheck="false">
                <small>Em branco = servidor sem login (relay interno).</small>
              </label>
              <label>Senha
                <input type="password" name="senha" maxlength="500" autocomplete="new-password"
                       placeholder="{{ $c->exists && $c->senha ? '•••••••• (gravada: em branco mantém)' : 'Senha da conta' }}">
                <small>Guardada criptografada; nunca aparece na tela.</small>
              </label>
            </div>
            @if ($c->exists && $c->senha)
              <label class="opcao"><input type="checkbox" name="apagar_senha" value="1"> <span>Apagar a senha gravada</span></label>
            @endif
          </fieldset>

          <fieldset>
            <legend>Remetente</legend>
            <div class="campos">
              <label>E-mail do remetente
                <input type="email" name="remetente_email" maxlength="150" required value="{{ old('remetente_email', $c->remetente_email) }}" placeholder="nao-responda@alumbra.com.br">
                <small>No Office 365, a conta do usuário acima precisa poder enviar como este e-mail.</small>
              </label>
              <label>Nome do remetente
                <input type="text" name="remetente_nome" maxlength="100" required value="{{ old('remetente_nome', $c->remetente_nome) }}">
              </label>
            </div>
          </fieldset>

          <fieldset>
            <legend>Opções</legend>
            <div class="campos">
              <label>Tempo limite (segundos)
                <input type="number" name="tempo_limite" min="5" max="60" required value="{{ old('tempo_limite', $c->tempo_limite) }}">
              </label>
            </div>
            <input type="hidden" name="verificar_certificado" value="0">
            <label class="opcao"><input type="checkbox" name="verificar_certificado" value="1" @checked(old('verificar_certificado', (int) $c->verificar_certificado) == 1)>
              <span><strong>Conferir o certificado do servidor</strong><small>Desmarque só para servidor interno com certificado próprio.</small></span></label>
            <input type="hidden" name="ativo" value="0">
            <label class="opcao"><input type="checkbox" name="ativo" value="1" @checked(old('ativo', (int) $c->ativo) == 1)>
              <span><strong>Envio ligado</strong><small>Desligado, nada sai: os avisos do site ficam na fila e saem quando ligar.</small></span></label>
          </fieldset>

          <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Gravar configuração</button></div>
          @if ($c->exists)
            <p class="suave"><small>Alterada por {{ $c->atualizadoPor?->nome ?? $c->criadoPor?->nome ?? '—' }} @dataHora($c->atualizado_em)</small></p>
          @endif
        </form>
      </section>
    </div>

    <aside class="wm-detalhe-lado">
      <section class="cartao" aria-labelledby="smtp-teste-titulo">
        <h2 id="smtp-teste-titulo">Enviar teste</h2>
        <p class="suave">Manda um e-mail curto com a configuração gravada.</p>
        <form method="post" action="{{ route('admin.smtp.testar') }}" class="formulario-vertical wm-form-lado"
              onsubmit="this.querySelector('[type=submit]').disabled = true">
          @csrf
          <label>Para
            <input type="email" name="email_teste" maxlength="150" required value="{{ old('email_teste', $emailTeste) }}">
          </label>
          <div class="acoes"><button class="botao secundario" type="submit" @disabled(! $c->exists)>@include('layouts.partials.icone', ['nome' => 'envelope']) Enviar teste</button></div>
          @unless ($c->exists)<small class="suave">Grave a configuração antes.</small>@endunless
        </form>
      </section>

      <section class="cartao wm-info" aria-labelledby="smtp-ajuda-titulo">
        <h2 id="smtp-ajuda-titulo">Exemplos</h2>
        <dl>
          <dt>Microsoft 365</dt>
          <dd><code>smtp.office365.com</code>, porta 587, STARTTLS. A caixa precisa ter o "SMTP autenticado" liberado no Exchange.</dd>
          <dt>Relay interno</dt>
          <dd>Servidor da rede, porta 25, sem criptografia e sem usuário.</dd>
        </dl>
      </section>
    </aside>
  </div>
</div>
<script>
  // Porta sugerida ao trocar a criptografia (só se a porta for uma das padrão).
  (function () {
    var cripto = document.querySelector('[data-smtp-cripto]'), porta = document.querySelector('[data-smtp-porta]');
    if (!cripto || !porta) return;
    var padrao = { tls: 587, ssl: 465, nenhuma: 25 };
    cripto.addEventListener('change', function () {
      if (['', '25', '465', '587'].indexOf(porta.value) >= 0) porta.value = padrao[cripto.value] || porta.value;
    });
  })();
</script>
@endsection
