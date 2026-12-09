@extends('layouts.portal')

@section('titulo', 'Parâmetros do Teams')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Parâmetros do Teams</h1>
  <p class="suave">O portal envia mensagens no Microsoft Teams em nome de uma <strong>conta remetente</strong> do Office 365
    (a Microsoft não deixa um sistema mandar chat sozinho). Conecte a conta uma vez; daqui saem os testes agora e, nas
    próximas etapas, os avisos, relatórios e mensagens agendadas.</p>

  <h2>Conta remetente</h2>
  <div class="pm-panorama teams-conta">
    <div><span>Situação</span><strong>
      @if ($conectada)<span class="etiqueta situacao-online">Conectada</span>@elseif ($conta)<span class="etiqueta situacao-inativo">Desconectada</span>@else<span class="etiqueta situacao-inativo">Nunca conectada</span>@endif
    </strong></div>
    <div><span>Conta</span><strong>{{ $conta?->conta_nome ?: '—' }}</strong>@if ($conta?->conta_email)<small class="suave">{{ $conta->conta_email }}</small>@endif</div>
    <div><span>Conectada em</span><strong>@if ($conta?->conectado_em)@dataHora($conta->conectado_em)@else — @endif</strong>@if ($conta?->conectadoPor)<small class="suave">por {{ $conta->conectadoPor->nome }}</small>@endif</div>
    <div><span>Último uso</span><strong>@if ($conta?->ultimo_uso_em)@dataHora($conta->ultimo_uso_em)@else — @endif</strong></div>
  </div>
  @if ($conta?->ultimo_erro)
    <p class="aviso erro" role="alert">Último erro da conta: {{ $conta->ultimo_erro }}</p>
  @endif
  <div class="acoes">
    <form method="post" action="{{ route('admin.teams.conectar') }}" style="display:inline">
      @csrf
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'perfil']) {{ $conectada ? 'Trocar a conta remetente' : 'Conectar conta remetente' }}</button>
    </form>
    @if ($conectada)
      <form method="post" action="{{ route('admin.teams.desconectar') }}" style="display:inline"
            onsubmit="return confirm('Desconectar a conta remetente? Nenhuma mensagem sai do portal até conectar de novo.')">
        @csrf
        <button class="botao secundario" type="submit">Desconectar</button>
      </form>
    @endif
  </div>

  <details class="teams-config">
    <summary>Configuração no Entra ID (uma vez, pelo administrador do Microsoft 365)</summary>
    <ol>
      <li>No registro do aplicativo do portal (o mesmo do login), em <strong>Autenticação › Web › URIs de redirecionamento</strong>, acrescente:
        <br><code>{{ $retorno }}</code></li>
      <li>Em <strong>Permissões de API › Microsoft Graph › Permissões delegadas</strong>, acrescente:
        <code>{{ implode(', ', array_diff($escopos, ['openid', 'profile', 'email'])) }}</code>
        e clique em <strong>Conceder consentimento do administrador</strong>.</li>
      <li>Use uma conta <strong>com licença do Teams</strong> como remetente (ex.: uma conta de serviço "OEE Alumbra" ou a sua):
        as mensagens aparecem no Teams com o nome dela. Para enviar a um canal, ela precisa ser membro da equipe.</li>
      <li>Clique em <strong>Conectar conta remetente</strong> e entre com essa conta. O acesso fica guardado criptografado e é
        renovado sozinho; se a senha mudar ou o acesso for revogado, conecte de novo.</li>
    </ol>
  </details>
</section>

<section class="cartao" style="margin-top:1.25rem" id="enviar">
  <h2 style="margin-top:0">Enviar mensagem</h2>
  @unless ($conectada)
    <p class="aviso alerta" role="status">Conecte a conta remetente para enviar.</p>
  @endunless
  <form method="post" action="{{ route('admin.teams.enviar') }}" class="formulario-vertical teams-envio" data-teams-envio
        data-url-grupos="{{ route('admin.teams.grupos') }}">
    @csrf
    <fieldset @disabled(! $conectada)>
      <fieldset class="teams-destino">
        <legend>Para</legend>
        <label class="opcao"><input type="radio" name="destino" value="usuario" @checked(old('destino', 'usuario') === 'usuario')> <span>Usuário do portal</span></label>
        <label class="opcao"><input type="radio" name="destino" value="grupo" @checked(old('destino') === 'grupo')> <span>Grupo do Teams (canal de equipe ou chat em grupo)</span></label>
      </fieldset>

      <label data-destino="usuario">Usuário <small class="suave">(ativos que já entraram no portal pelo Office 365: {{ $usuarios->count() }})</small>
        <select name="usuario_id" data-busca="Buscar por nome ou e-mail…" data-rotulo="Usuário" required>
          <option value="">Escolha o usuário…</option>
          @foreach ($usuarios as $us)
            <option value="{{ $us->id }}" @selected((int) old('usuario_id') === (int) $us->id)>{{ $us->nome }} — {{ $us->email }}</option>
          @endforeach
        </select>
        @error('usuario_id')<span class="erro">{{ $message }}</span>@enderror
      </label>

      <div data-destino="grupo" hidden>
        <label>Grupo do Teams <small class="suave">(equipes e chats em grupo de que a conta remetente participa)</small>
          <select name="grupo" data-rotulo="Grupo do Teams" data-teams-grupos required disabled>
            <option value="">Carregando…</option>
          </select>
        </label>
        <input type="hidden" name="grupo_nome" data-teams-grupo-nome value="{{ old('grupo_nome') }}">
        <p class="suave teams-grupos-info" data-teams-grupos-info>
          <button type="button" class="botao pequeno secundario" data-teams-atualizar>@include('layouts.partials.icone', ['nome' => 'atualizar']) Atualizar lista</button>
        </p>
        @error('grupo')<span class="erro">{{ $message }}</span>@enderror
      </div>

      <label>Mensagem
        <textarea name="texto" rows="5" maxlength="{{ \App\Services\Teams\MensageiroTeams::TEXTO_MAX }}" required
                  placeholder="Escreva a mensagem. Quebras de linha são mantidas.">{{ old('texto') }}</textarea>
        @error('texto')<span class="erro">{{ $message }}</span>@enderror
      </label>
      <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mensagem']) Enviar pelo Teams</button></div>
    </fieldset>
  </form>
</section>

<section class="cartao" style="margin-top:1.25rem" id="gatilhos">
  <h2 style="margin-top:0">Gatilhos</h2>
  <p class="suave">Mensagens automáticas: cada gatilho vigia uma informação do portal e avisa pelo Teams quem você escolher.
    Verificados a cada minuto (a mensagem sai em até 1 minuto depois da sincronização). Ao ligar, só o que acontecer
    dali para frente é avisado.</p>
  @unless ($conectada)
    <p class="aviso alerta" role="status">Sem conta remetente conectada os avisos ficam na fila e saem quando ela for conectada.</p>
  @endunless
  <div class="teams-gatilhos">
    @foreach ($gatilhos as $g)
      @php
        $info = $catalogo[$g->chave];
        $usuariosMarcados = $g->destinos->where('tipo', 'usuario')->pluck('usuario_id')->map(fn ($id) => (int) $id)->all();
        $gruposMarcados = $g->destinos->where('tipo', 'grupo')->pluck('grupo_nome', 'grupo_ref')->all();
        $gruposLista = collect($gruposTeams)->pluck('nome', 'valor')->all() + $gruposMarcados;
      @endphp
      <form method="post" action="{{ route('admin.teams.gatilhos.salvar', $g) }}" class="teams-gatilho" id="gatilho-{{ $g->id }}">
        @csrf @method('put')
        <div class="teams-gatilho-topo">
          <div>
            <h3>{{ $info['nome'] }} <span class="etiqueta {{ $g->ativo ? 'situacao-online' : 'situacao-inativo' }}">{{ $g->ativo ? 'Ligado' : 'Desligado' }}</span></h3>
            <p class="suave">{{ $info['descricao'] }}</p>
            @if ($g->ativo && $g->ativado_em)
              <small class="suave">Ligado em @dataHora($g->ativado_em)@if ($g->verificado_em) · última verificação @dataHora($g->verificado_em)@endif</small>
            @endif
          </div>
          <label class="opcao"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($g->ativo)> <span>Ligado</span></label>
        </div>
        <div class="teams-gatilho-destinos">
          @include('partials.escolha-multipla', [
            'nome' => 'usuarios[]', 'titulo' => 'Usuários', 'vazio' => 'Nenhum usuário',
            'busca' => 'Buscar por nome ou e-mail…', 'semItens' => 'Nenhum usuário ativo entrou pelo Office 365 ainda.',
            'itens' => $usuarios->map(fn ($us) => ['valor' => $us->id, 'nome' => $us->nome, 'detalhe' => $us->email,
                'marcado' => in_array((int) $us->id, $usuariosMarcados, true)])->all(),
          ])
          @include('partials.escolha-multipla', [
            'nome' => 'grupos[]', 'titulo' => 'Grupos do Teams', 'vazio' => 'Nenhum grupo',
            'busca' => 'Buscar equipe, canal ou chat…',
            'semItens' => $conectada ? 'A conta remetente não participa de equipes nem chats em grupo.' : 'Conecte a conta remetente para escolher grupos do Teams.',
            'itens' => collect($gruposLista)->map(fn ($nome, $ref) => ['valor' => $ref, 'nome' => $nome,
                'marcado' => array_key_exists($ref, $gruposMarcados)])->values()->all(),
          ])
          @foreach ($gruposLista as $ref => $nome)<input type="hidden" name="grupos_nomes[{{ $ref }}]" value="{{ $nome }}">@endforeach
        </div>
        <div class="acoes"><button class="botao" type="submit">Salvar gatilho</button></div>
      </form>
    @endforeach
  </div>

  @if ($ultimosAvisos->isNotEmpty())
    <h3>Últimos avisos dos gatilhos</h3>
    <div class="rolagem">
      <table class="tabela">
        <thead><tr><th>Quando</th><th>Gatilho</th><th>Mensagem</th><th>Situação</th></tr></thead>
        <tbody>
        @foreach ($ultimosAvisos as $a)
          <tr>
            <td style="white-space:nowrap">@dataHora($a->criado_em)</td>
            <td><small>{{ $catalogo[$gatilhos->firstWhere('id', $a->gatilho_id)?->chave]['nome'] ?? '—' }}</small></td>
            <td class="quebra"><small>{{ $a->texto }}</small></td>
            <td>
              @if ($a->situacao === 'enviado')<span class="etiqueta situacao-online">Enviado</span>
              @elseif ($a->situacao === 'pendente')<span class="etiqueta situacao-inativo">Na fila</span>
              @else<span class="etiqueta teams-erro">Erro</span><br><small class="erro">{{ $a->erro }}</small>
                @if ($a->tentativas >= \App\Services\Teams\GatilhosTeams::TENTATIVAS)<br><small class="suave">desistiu após {{ $a->tentativas }} tentativas</small>@endif
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  @endif
</section>

<section class="cartao" style="margin-top:1.25rem">
  <h2 style="margin-top:0">Mensagens enviadas</h2>
  @if ($historico->isEmpty())
    <p class="suave">Nenhuma mensagem enviada ainda.</p>
  @else
    <div class="rolagem">
      <table class="tabela">
        <thead><tr><th>Quando</th><th>Para</th><th>Mensagem</th><th>Situação</th><th>Enviada por</th></tr></thead>
        <tbody>
        @foreach ($historico as $m)
          <tr>
            <td style="white-space:nowrap">@dataHora($m->criado_em)</td>
            <td><strong>{{ $m->destino_nome }}</strong><br><small class="suave">{{ \App\Models\Teams\MensagemTeams::TIPOS[$m->destino_tipo] ?? $m->destino_tipo }}@if ($m->gatilho) · gatilho {{ $catalogo[$m->gatilho->chave]['nome'] ?? '' }}@endif</small></td>
            <td class="quebra"><small>{{ \Illuminate\Support\Str::limit($m->texto, 160) }}</small></td>
            <td>
              @if ($m->status === 'enviada')<span class="etiqueta situacao-online">Enviada</span>
              @else<span class="etiqueta teams-erro">Erro</span><br><small class="erro">{{ $m->erro }}</small>@endif
            </td>
            <td><small>{{ $m->enviadoPor?->nome ?? '—' }}</small>@if ($m->remetente_email)<br><small class="suave">como {{ $m->remetente_email }}</small>@endif</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
    {{ $historico->links() }}
  @endif
</section>

<script>
  (function () {
    var form = document.querySelector('[data-teams-envio]');
    if (!form) return;
    var radios = form.querySelectorAll('input[name="destino"]'), grupos = form.querySelector('[data-teams-grupos]');
    var nome = form.querySelector('[data-teams-grupo-nome]'), info = form.querySelector('[data-teams-grupos-info]');
    var antigo = @json(old('grupo')), carregado = false;

    function carregar(atualizar) {
      grupos.disabled = true;
      grupos.innerHTML = '<option value="">Carregando…</option>';
      fetch(form.dataset.urlGrupos + (atualizar ? '?atualizar=1' : ''), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (d) { return [r.ok, d]; }); })
        .then(function (res) {
          var d = res[1];
          grupos.innerHTML = '';
          var vazio = document.createElement('option'); vazio.value = '';
          if (!res[0]) { vazio.textContent = 'Não foi possível carregar: ' + (d.erro || 'erro'); grupos.appendChild(vazio); return; }
          vazio.textContent = d.grupos.length ? 'Escolha o grupo…' : 'A conta remetente não participa de equipes nem chats em grupo';
          grupos.appendChild(vazio);
          d.grupos.forEach(function (g) {
            var o = document.createElement('option'); o.value = g.valor; o.textContent = g.nome; o.selected = g.valor === antigo;
            grupos.appendChild(o);
          });
          grupos.disabled = false; carregado = true; atualizarNome();
        })
        .catch(function () { grupos.innerHTML = '<option value="">Não foi possível carregar a lista.</option>'; });
    }
    function atualizarNome() { var o = grupos.options[grupos.selectedIndex]; nome.value = o && o.value ? o.textContent : ''; }
    function aplicar() {
      var atual = form.querySelector('input[name="destino"]:checked').value;
      form.querySelectorAll('[data-destino]').forEach(function (b) {
        var ativo = b.dataset.destino === atual;
        b.hidden = !ativo;
        b.querySelectorAll('select, input').forEach(function (c) { if (c !== grupos || carregado || !ativo) c.disabled = !ativo; });
      });
      if (atual === 'grupo' && !carregado) carregar(false);
    }
    radios.forEach(function (r) { r.addEventListener('change', aplicar); });
    grupos.addEventListener('change', atualizarNome);
    form.querySelector('[data-teams-atualizar]').addEventListener('click', function () { carregar(true); });
    if (!form.querySelector('fieldset[disabled]')) aplicar();
  })();
</script>
@endsection
