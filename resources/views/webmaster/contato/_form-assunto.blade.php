{{-- Formulário do assunto (novo ou edição). Parâmetros: assunto (ou null), destinatarios (DestinatariosSite). --}}
@php($destinos = $assunto ? $assunto->destinatarios : collect())
<form method="post" action="{{ $assunto ? route('webmaster.contato.assuntos.update', $assunto) : route('webmaster.contato.assuntos.store') }}" class="wm-form-assunto">
  @csrf
  @if ($assunto) @method('PUT') @endif
  <div class="campos">
    <label>Nome no site
      <input type="text" name="nome" maxlength="100" required value="{{ old('nome', $assunto?->nome) }}" placeholder="Ex.: Trabalhe conosco" @if (! $assunto) autofocus @endif>
      <small>Como aparece na lista "Qual é o objetivo do contato?".</small>
    </label>
    <label><span>Para que serve <span class="suave">(opcional, só no portal)</span></span>
      <input type="text" name="descricao" maxlength="255" value="{{ old('descricao', $assunto?->descricao) }}" placeholder="Ex.: dúvidas de lojistas sobre pedidos">
    </label>
  </div>
  <fieldset class="wm-destinos">
    <legend>Quem recebe por e-mail</legend>
    <p class="suave">Cada mensagem deste assunto vai para todos abaixo. "Responder" no e-mail vai direto para quem escreveu.</p>
    <div class="wm-destinos-grade">
      @include('partials.escolha-multipla', [
          'nome' => 'usuarios[]', 'titulo' => 'Usuários do portal', 'vazio' => 'Nenhum usuário',
          'itens' => $destinatarios->itensUsuarios($destinos), 'busca' => 'Buscar por nome ou e-mail…',
          'semItens' => 'Nenhum usuário ativo com e-mail.',
      ])
      <label class="wm-emails">Outros e-mails
        <textarea name="emails" rows="3" maxlength="3000" placeholder="sac@alumbra.com.br&#10;um por linha ou separados por vírgula">{{ old('emails', $destinatarios->emailsDigitados($destinos)) }}</textarea>
        <small>Para caixas compartilhadas ou quem não usa o portal.</small>
      </label>
    </div>
  </fieldset>
  <label class="opcao wm-opcao-site">
    <input type="hidden" name="ativo" value="0">
    <input type="checkbox" name="ativo" value="1" @checked(old('ativo', $assunto ? (int) $assunto->ativo : 1) == 1)>
    <span><strong>Mostrar no site</strong><small>Desmarcado, o assunto continua aqui, mas some da lista do site.</small></span>
  </label>
  <div class="acoes">
    <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) {{ $assunto ? 'Gravar alterações' : 'Incluir assunto' }}</button>
    <a class="botao secundario" href="{{ route('webmaster.contato.assuntos') }}">Cancelar</a>
  </div>
</form>
