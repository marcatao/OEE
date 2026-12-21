@extends('layouts.portal')

@section('titulo', $api->exists ? 'Editar '.$api->nome : 'Nova API monitorada')

@php use App\Models\MonitorApis\ApiMonitorada as Api; @endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha"><a href="{{ route('admin.monitor-apis', ['aba' => 'apis']) }}">Monitoramento de APIs</a></p>
  <h1>{{ $api->exists ? 'Editar '.$api->nome : 'Nova API monitorada' }}</h1>

  <form method="post" action="{{ $api->exists ? route('admin.monitor-apis.atualizar', $api) : route('admin.monitor-apis.salvar') }}" autocomplete="off">
    @csrf
    @if ($api->exists) @method('PUT') @endif

    <fieldset><legend>Identificação</legend>
      <div class="campos">
        <label>Código<input name="codigo" maxlength="59" required pattern="[a-z0-9][a-z0-9._\-]{1,58}" value="{{ old('codigo', $api->codigo) }}" placeholder="protheus-pedidos" spellcheck="false"
          data-aviso-faltando="Informe o código (letras minúsculas, números, . - _)."></label>
        <label>Nome<input name="nome" maxlength="150" required value="{{ old('nome', $api->nome) }}"></label>
        <label>Origem<select name="sistema_origem" required>@foreach (Api::SISTEMAS as $v => $r)<option value="{{ $v }}" @selected(old('sistema_origem', $api->sistema_origem) === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Ambiente<select name="ambiente" required>@foreach (Api::AMBIENTES as $v => $r)<option value="{{ $v }}" @selected(old('ambiente', $api->ambiente) === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Situação<select name="situacao" required>@foreach (Api::SITUACOES as $v => $r)<option value="{{ $v }}" @selected(old('situacao', $api->situacao) === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Criticidade<select name="criticidade" required>@foreach (Api::CRITICIDADES as $v => $r)<option value="{{ $v }}" @selected(old('criticidade', $api->criticidade) === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Versão<input name="versao" maxlength="20" value="{{ old('versao', $api->versao) }}" placeholder="v1"></label>
        <label class="mon-largo">Descrição<textarea name="descricao" rows="2" maxlength="2000">{{ old('descricao', $api->descricao) }}</textarea></label>
      </div>
      <p class="suave mon-pequeno">Só as APIs Ativas ou Depreciadas são verificadas. Para tirar uma API do ar no catálogo, mude para Desativada (nada é apagado).</p>
    </fieldset>

    <fieldset><legend>Endereço e verificação</legend>
      <div class="campos">
        <label class="mon-largo">Endereço base<input type="url" name="base_url" maxlength="500" required value="{{ old('base_url', $api->base_url) }}" placeholder="https://protheus.alumbra.com.br:8181/rest" spellcheck="false"></label>
        @unless ($api->exists)
          <label>Caminho de saúde (opcional)<input name="caminho_saude" maxlength="300" value="{{ old('caminho_saude') }}" placeholder="/health"></label>
        @endunless
        <label>Falhas seguidas para abrir incidente<input type="number" name="falhas_para_incidente" min="1" max="20" required value="{{ old('falhas_para_incidente', $api->falhas_para_incidente) }}"></label>
        <label class="mon-check"><input type="hidden" name="validar_tls" value="0"><input type="checkbox" name="validar_tls" value="1" @checked(old('validar_tls', $api->validar_tls))> Conferir o certificado TLS (desligue só para certificado interno)</label>
      </div>
    </fieldset>

    <fieldset><legend>Credencial usada pelo monitor</legend>
      <div class="campos">
        <label>Autenticação<select name="auth_tipo" required>@foreach (Api::AUTENTICACOES as $v => $r)<option value="{{ $v }}" @selected(old('auth_tipo', $api->auth_tipo) === $v)>{{ $r }}</option>@endforeach</select></label>
        <label>Cabeçalho (API Key)<input name="auth_cabecalho" maxlength="60" value="{{ old('auth_cabecalho', $api->auth_cabecalho) }}" placeholder="X-API-Key"></label>
        <label class="mon-largo">Valor (Basic = usuario:senha)
          <input type="password" name="auth_valor" maxlength="2000" autocomplete="new-password" placeholder="{{ $api->temSegredo() ? 'cadastrada — deixe em branco para manter' : 'não cadastrada' }}"></label>
        @if ($api->temSegredo())
          <label class="mon-check"><input type="checkbox" name="limpar_segredo" value="1"> Apagar a credencial cadastrada</label>
        @endif
      </div>
      <p class="suave mon-pequeno">Fica cifrada pela chave do portal e nunca volta para a tela. Use um usuário só de leitura, próprio para o monitor.</p>
    </fieldset>

    <fieldset><legend>Responsável e governança</legend>
      <div class="campos">
        <label>Responsável (usuário do portal)
          <select name="responsavel_id" data-busca="Buscar por nome ou e-mail…"><option value="">—</option>
            @foreach ($usuarios as $us)<option value="{{ $us->id }}" @selected((int) old('responsavel_id', $api->responsavel_id) === (int) $us->id)>{{ $us->nome }} ({{ $us->email }})</option>@endforeach
          </select></label>
        <label>Ou e-mail do responsável<input type="email" name="responsavel_email" maxlength="160" value="{{ old('responsavel_email', $api->responsavel_email) }}"></label>
        <label>Documentação<input type="url" name="documentacao_url" maxlength="500" value="{{ old('documentacao_url', $api->documentacao_url) }}"></label>
        <label>OpenAPI (Swagger)<input type="url" name="openapi_url" maxlength="500" value="{{ old('openapi_url', $api->openapi_url) }}"></label>
        <label>Limite desejado (req/min)<input type="number" name="limite_req_min" min="1" value="{{ old('limite_req_min', $api->limite_req_min) }}"></label>
        <label>Descontinuação prevista<input type="date" name="descontinuacao_em" value="{{ old('descontinuacao_em', $api->descontinuacao_em?->format('Y-m-d')) }}"></label>
        <label class="mon-check"><input type="checkbox" name="dados_pessoais" value="1" @checked(old('dados_pessoais', $api->dados_pessoais))> Trata dados pessoais (LGPD)</label>
      </div>
      <p class="suave mon-pequeno">O responsável recebe os alertas por e-mail. O limite é só informativo: o portal não bloqueia tráfego.</p>
    </fieldset>

    <div class="mon-acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ $api->exists ? route('admin.monitor-apis.ver', $api) : route('admin.monitor-apis', ['aba' => 'apis']) }}">Cancelar</a>
    </div>
  </form>
</section>
@endsection
