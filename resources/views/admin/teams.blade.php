@extends('layouts.portal')

@section('titulo', 'Parâmetros do Teams')

@section('conteudo')
<section class="cartao teams-topo">
  {{-- 16/12/2026 (pedido do usuário): topo compacto para sobrar espaço aos gatilhos; a explicação fica no "Como funciona". --}}
  <div class="teams-topo-linha">
    <div>
      <p class="trilha">Segurança</p>
      <h1>Parâmetros do Teams</h1>
    </div>
    <div class="teams-topo-acoes">
      <form method="post" action="{{ route('admin.teams.conectar') }}">
        @csrf
        <button class="botao pequeno" type="submit">@include('layouts.partials.icone', ['nome' => 'perfil']) {{ $conectada ? 'Trocar a conta remetente' : 'Conectar conta remetente' }}</button>
      </form>
      @if ($conectada)
        <form method="post" action="{{ route('admin.teams.desconectar') }}"
              onsubmit="return confirm('Desconectar a conta remetente? Nenhuma mensagem sai do portal até conectar de novo.')">
          @csrf
          <button class="botao pequeno secundario" type="submit">Desconectar</button>
        </form>
      @endif
    </div>
  </div>
  <p class="teams-conta-linha">
    <span class="suave">Conta remetente</span>
    @if ($conectada)<span class="etiqueta situacao-online">Conectada</span>@elseif ($conta)<span class="etiqueta situacao-inativo">Desconectada</span>@else<span class="etiqueta situacao-inativo">Nunca conectada</span>@endif
    @if ($conta)
      <strong>{{ $conta->conta_nome ?: '—' }}</strong>@if ($conta->conta_email) <span class="suave">{{ $conta->conta_email }}</span>@endif
      @if ($conta->conectado_em)<span class="teams-conta-sep" aria-hidden="true">·</span><span>conectada em @dataHora($conta->conectado_em)@if ($conta->conectadoPor) <span class="suave">por {{ $conta->conectadoPor->nome }}</span>@endif</span>@endif
      @if ($conta->ultimo_uso_em)<span class="teams-conta-sep" aria-hidden="true">·</span><span>último uso @dataHora($conta->ultimo_uso_em)</span>@endif
    @endif
  </p>
  @if ($conta?->ultimo_erro)
    <p class="aviso erro" role="alert">Último erro da conta: {{ $conta->ultimo_erro }}</p>
  @endif

  <details class="teams-config">
    <summary>Como funciona a conta remetente e configuração no Entra ID (uma vez, pelo administrador do Microsoft 365)</summary>
    <p class="suave">O portal envia mensagens no Microsoft Teams em nome de uma <strong>conta remetente</strong> do Office 365
      (a Microsoft não deixa um sistema mandar chat sozinho). Conecte a conta uma vez; daqui saem os testes, os avisos dos
      gatilhos e as mensagens agendadas.</p>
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

{{-- Bot Intranet Alumbra (18/12/2026, decisão do usuário: UM bot para todos os serviços da Intranet no Teams). Cada serviço
     vem de BotTeams::SERVICOS; os gatilhos que ele usa ganham a etiqueta "Bot" na lista de Gatilhos. --}}
{{-- Começa RECOLHIDO (pedido do usuário em 18/12/2026), como os outros grupos; abre pelo endereço (#bot-intranet). --}}
<details class="cartao teams-grupo teams-bot" id="bot-intranet" data-teams-grupo>
  <summary class="teams-grupo-titulo">
    <h2>{{ $bot['nome'] }}</h2>
    @if ($bot['configurado'])<span class="etiqueta situacao-online">Configurado</span>@else<span class="etiqueta situacao-inativo">Desligado</span>@endif
    <span class="suave">{{ count($bot['servicos']) }} {{ count($bot['servicos']) === 1 ? 'serviço' : 'serviços' }} ·
      {{ collect($bot['servicos'])->where('situacao', 'ativo')->count() }} em uso</span>
  </summary>
  <p class="suave teams-bot-explica">Um só bot no Teams para todos os serviços da Intranet: cada serviço manda cartões com botões e
    grava no portal o que a pessoa responder. Bot desligado ou com falha = os gatilhos seguem mandando a mensagem com links,
    pela conta remetente.</p>
  <ul class="teams-bot-fatos">
    <li><span class="suave">App no Teams</span> <strong>{{ $bot['nome'] }}</strong> <span class="suave">· pacote {{ $bot['versao'] }}</span></li>
    <li><span class="suave">ID do bot</span> <code>{{ $bot['app_id'] !== '' ? $bot['app_id'] : '—' }}</code></li>
    <li><span class="suave">Catálogo do Teams</span>
      @if ($bot['catalogo'])<span class="etiqueta situacao-online">Informado</span>@else<span class="etiqueta situacao-inativo">Falta</span>@endif</li>
    <li><span class="suave">Serviços</span> <strong>{{ count($bot['servicos']) }}</strong>
      <span class="suave">· {{ collect($bot['servicos'])->where('situacao', 'ativo')->count() }} em uso</span></li>
  </ul>

  <h3 class="teams-bot-subtitulo">Serviços do bot</h3>
  <div class="teams-bot-lista">
    @foreach ($bot['servicos'] as $sv)
      <article class="teams-bot-servico" id="bot-servico-{{ $sv['servico']->chave() }}">
        <header class="teams-bot-servico-topo">
          <h4>{{ $sv['servico']->nome() }}</h4>
          @if ($sv['situacao'] === 'ativo')<span class="etiqueta situacao-online">Em uso</span>
          @elseif ($sv['situacao'] === 'gatilhos_desligados')<span class="etiqueta situacao-inativo">Gatilhos desligados</span>
          @else<span class="etiqueta situacao-inativo">Bot desligado</span>@endif
        </header>
        <p class="teams-bot-servico-descricao">{{ $sv['servico']->descricao() }}</p>
        <dl class="teams-bot-servico-dados">
          <div><dt>No Teams</dt><dd>{{ $sv['servico']->interacao() }}</dd></div>
          <div><dt>Quem recebe</dt><dd>{{ $sv['servico']->destinatarios() }}</dd></div>
          <div><dt>Gatilhos</dt><dd>
            <ul class="teams-bot-gatilhos">
              @foreach ($sv['gatilhos'] as $g)
                <li><a href="#gatilho-{{ $g->id }}">{{ $catalogo[$g->chave]['nome'] ?? $g->chave }}</a>
                  @if ($g->ativo)<span class="etiqueta situacao-online">Ligado</span>@else<span class="etiqueta situacao-inativo">Desligado</span>@endif</li>
              @endforeach
            </ul>
          </dd></div>
          <div><dt>Últimos 30 dias</dt><dd>
            <ul class="teams-bot-numeros">
              @foreach ($sv['indicadores'] as $rotulo => $n)<li><span>{{ $rotulo }}</span> <strong>{{ number_format($n, 0, ',', '.') }}</strong></li>@endforeach
            </ul>
          </dd></div>
        </dl>
      </article>
    @endforeach
  </div>
  <p class="suave teams-bot-nota">Serviço novo no bot = acrescentado pela TI no portal (<code>BotTeams::SERVICOS</code>); ele aparece
    aqui com os seus gatilhos.</p>

  <details class="teams-config" id="bot-configuracao">
    <summary>Configuração no Entra ID, Azure e Teams (uma vez, pelo administrador do Microsoft 365)</summary>
    <ol>
      <li><strong>Portal do Azure › Criar recurso › Azure Bot</strong>: plano <strong>F0 (gratuito)</strong>, tipo
        <strong>Locatário único</strong>, "Criar ID de Aplicativo Microsoft". Em <strong>Configuração</strong>, ponto de
        extremidade de mensagens:<br><code>{{ $bot['endpoint'] }}</code>. Em <strong>Canais</strong>, ative o
        <strong>Microsoft Teams</strong> (Direct Line e Web Chat sem sites: o portal só aceita o Teams).</li>
      <li>No registro do aplicativo do bot (<strong>Configuração › Gerenciar senha</strong>): <strong>segredo do cliente</strong>
        (anote a data de vencimento; vencido, o bot para e os avisos voltam aos links). Em <strong>Permissões de API ›
        Microsoft Graph › Permissões de aplicativo</strong>: <code>TeamsAppInstallation.ReadWriteSelfForUser.All</code>, com o
        consentimento do administrador.</li>
      <li>No <code>.env</code> do servidor: <code>TEAMS_BOT_APP_ID</code> e <code>TEAMS_BOT_SEGREDO</code>; depois
        <code>php artisan config:cache</code>.</li>
      <li>Baixe o pacote do app e carregue em <strong>Centro de administração do Teams › Aplicativos do Teams › Gerenciar
        aplicativos</strong> (app já carregado: <strong>Upload file</strong> na página dele). O <strong>ID do aplicativo</strong>
        de lá vai em <code>TEAMS_BOT_CATALOGO_ID</code>.</li>
    </ol>
    @if ($bot['app_id'] !== '')
      <p><a class="botao pequeno secundario" href="{{ route('admin.teams.bot.pacote') }}">Baixar pacote do app do Teams (.zip)</a></p>
    @endif
  </details>
</details>

{{-- Enviar mensagem, Últimos avisos e Mensagens enviadas começam RECOLHIDOS (pedido do usuário em 16/12/2026); abrem
     pelo endereço (#enviar, paginação) e o Enviar abre sozinho com erro do envio. --}}
<details class="cartao teams-grupo" id="enviar" data-teams-grupo @if ($errors->hasAny(['destino', 'usuario_id', 'grupo', 'texto']) || old('texto') !== null) open @endif>
  <summary class="teams-grupo-titulo">
    <h2>Enviar mensagem</h2>
    <span class="suave">para um usuário do portal ou um grupo do Teams</span>
  </summary>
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
</details>

<section class="cartao" style="margin-top:1.25rem" id="gatilhos">
  <h2 style="margin-top:0">Gatilhos</h2>
  <p class="suave">Mensagens automáticas: cada gatilho vigia uma informação do portal e avisa pelo Teams quem você escolher.
    Verificados a cada minuto (a mensagem sai em até 1 minuto depois da sincronização). Ao ligar, só o que acontecer
    dali para frente é avisado.</p>
  @unless ($conectada)
    <p class="aviso alerta" role="status">Sem conta remetente conectada os avisos ficam na fila e saem quando ela for conectada.</p>
  @endunless
  <div class="teams-gt-filtros" data-teams-gt-filtros>
    <label>Buscar
      <input type="search" data-teams-gt-busca placeholder="Gatilho, usuário ou grupo…" aria-label="Buscar gatilho, usuário ou grupo">
    </label>
    <label>Situação
      <select data-teams-gt-situacao aria-label="Filtrar pela situação">
        <option value="">Todos</option><option value="1">Ligados</option><option value="0">Desligados</option><option value="bot">Usam o bot</option>
      </select>
    </label>
    <span class="suave" data-teams-gt-contagem aria-live="polite">{{ $gatilhos->count() }} gatilhos</span>
  </div>

  <div class="teams-gt" role="table" aria-label="Gatilhos de mensagens">
    <div class="teams-gt-linha teams-gt-cabecalho" role="row">
      <span role="columnheader">Gatilho</span><span role="columnheader">Usuários</span><span role="columnheader">Grupos do Teams</span>
      <span role="columnheader">Ligado</span><span role="columnheader"><span class="sr-only">Salvar</span></span>
    </div>
    @foreach ($gatilhos as $g)
      @php
        $info = $catalogo[$g->chave];
        $usuariosMarcados = $g->destinos->where('tipo', 'usuario')->pluck('usuario_id')->map(fn ($id) => (int) $id)->all();
        $gruposMarcados = $g->destinos->where('tipo', 'grupo')->pluck('grupo_nome', 'grupo_ref')->all();
        $gruposLista = collect($gruposTeams)->pluck('nome', 'valor')->all() + $gruposMarcados;
        $doSolicitante = \App\Services\Teams\GatilhosTeams::paraSolicitante($g->chave);
        $servicoBot = $bot['gatilhos'][$g->chave] ?? null;
        $textoBusca = mb_strtolower($info['nome'].' '.$info['descricao'].' '.($doSolicitante ? 'solicitante ' : '').($servicoBot ? 'bot '.$bot['nome'].' '.$servicoBot.' ' : '').$g->destinos->map(fn ($d) => $d->nome())->implode(' '));
      @endphp
      <form method="post" action="{{ route('admin.teams.gatilhos.salvar', $g) }}" class="teams-gt-linha" role="row" id="gatilho-{{ $g->id }}"
            data-teams-gt data-busca-texto="{{ $textoBusca }}" data-ativo="{{ $g->ativo ? 1 : 0 }}" data-bot="{{ $servicoBot ? 1 : 0 }}">
        @csrf @method('put')
        <div class="teams-gt-info" role="cell">
          <span class="teams-gt-nome"><strong>{{ $info['nome'] }}</strong>
          @if ($servicoBot)<a class="etiqueta teams-etq-bot" href="#bot-intranet" title="Com o bot configurado, este gatilho manda pelo {{ $bot['nome'] }} (serviço {{ $servicoBot }})">Bot · {{ $servicoBot }}</a>@endif</span>
          <small class="suave">{{ $info['descricao'] }}</small>
          @if ($g->ativo && $g->ativado_em)
            <small class="suave">Ligado em @dataHora($g->ativado_em)@if ($g->verificado_em) · verificado @dataHora($g->verificado_em)@endif</small>
          @endif
        </div>
        @if ($doSolicitante)
        {{-- Gatilhos Teams SS (16/12/2026): quem recebe é o solicitante de cada chamado. --}}
        <div role="cell" data-rotulo="Quem recebe" class="teams-gt-solicitante">
          <span class="etiqueta">Solicitante do chamado</span>
          <small class="suave">Cada aviso vai para quem pediu o serviço (se já entrou pelo Office 365). O que ele mesmo fez não é avisado.</small>
        </div>
        @else
        <div role="cell" data-rotulo="Usuários">
          @include('admin._teams-destinos', [
            'id' => 'gatilho-'.$g->id.'-usuarios', 'gatilho' => $info['nome'], 'titulo' => 'Usuários que recebem',
            'nome' => 'usuarios[]', 'singular' => 'usuário', 'plural' => 'usuários', 'vazio' => 'Nenhum usuário',
            'busca' => 'Buscar por nome ou e-mail…', 'semItens' => 'Nenhum usuário ativo entrou pelo Office 365 ainda.',
            'itens' => $usuarios->map(fn ($us) => ['valor' => $us->id, 'nome' => $us->nome, 'detalhe' => $us->email,
                'marcado' => in_array((int) $us->id, $usuariosMarcados, true)])->all(),
          ])
        </div>
        <div role="cell" data-rotulo="Grupos do Teams">
          @include('admin._teams-destinos', [
            'id' => 'gatilho-'.$g->id.'-grupos', 'gatilho' => $info['nome'], 'titulo' => 'Grupos do Teams que recebem',
            'nome' => 'grupos[]', 'singular' => 'grupo', 'plural' => 'grupos', 'vazio' => 'Nenhum grupo',
            'busca' => 'Buscar equipe, canal ou chat…',
            'semItens' => $conectada ? 'A conta remetente não participa de equipes nem chats em grupo.' : 'Conecte a conta remetente para escolher grupos do Teams.',
            'itens' => collect($gruposLista)->map(fn ($nome, $ref) => ['valor' => $ref, 'nome' => $nome,
                'marcado' => array_key_exists($ref, $gruposMarcados)])->values()->all(),
          ])
          @foreach ($gruposLista as $ref => $nome)<input type="hidden" name="grupos_nomes[{{ $ref }}]" value="{{ $nome }}">@endforeach
        </div>
        @endif
        <div role="cell" data-rotulo="Ligado">
          <input type="hidden" name="ativo" value="0">
          <label class="teams-chave" title="Ligar ou desligar este gatilho">
            <input type="checkbox" name="ativo" value="1" role="switch" @checked($g->ativo) aria-label="Gatilho {{ $info['nome'] }} ligado">
            <span class="teams-chave-trilho" aria-hidden="true"></span>
            <span class="teams-chave-texto">{{ $g->ativo ? 'Ligado' : 'Desligado' }}</span>
          </label>
        </div>
        <div role="cell"><button class="botao pequeno" type="submit">Salvar alterações</button></div>
      </form>
    @endforeach
    <p class="suave teams-gt-vazio" data-teams-gt-vazio hidden>Nenhum gatilho com esse filtro.</p>
  </div>

</section>

{{-- 16/12/2026 (pedido do usuário): avisos e mensagens em grupos recolhidos, uma linha por registro (clique abre a
     mensagem inteira) e 10 por página. --}}
<details class="cartao teams-grupo" id="ultimos-avisos" data-teams-grupo>
  <summary class="teams-grupo-titulo">
    <h2>Últimos avisos dos gatilhos</h2>
    <span class="suave">{{ $ultimosAvisos->total() }} {{ $ultimosAvisos->total() === 1 ? 'aviso' : 'avisos' }}</span>
  </summary>
  @if ($ultimosAvisos->isEmpty())
    <p class="suave">Nenhum aviso dos gatilhos ainda.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Últimos avisos dos gatilhos">
      <table class="tabela teams-lista">
        <colgroup><col class="teams-col-quando"><col class="teams-col-quem"><col><col class="teams-col-situacao"></colgroup>
        <thead><tr><th>Quando</th><th>Gatilho</th><th>Mensagem</th><th>Situação</th></tr></thead>
        <tbody>
        @foreach ($ultimosAvisos as $a)
          @php($nomeGatilho = $catalogo[$gatilhos->firstWhere('id', $a->gatilho_id)?->chave]['nome'] ?? '—')
          <tr>
            <td class="teams-uma-linha">@dataHora($a->criado_em)</td>
            <td class="teams-uma-linha" title="{{ $nomeGatilho }}{{ $a->usuario ? ' — para '.$a->usuario->nome : '' }}">{{ $nomeGatilho }}@if ($a->usuario) <span class="suave">· {{ $a->usuario->nome }}</span>@endif</td>
            <td>
              <details class="teams-msg">
                <summary class="teams-uma-linha">{{ \App\Services\Teams\MensageiroTeams::resumo($a->texto) }}</summary>
                <div class="teams-msg-corpo">
                  <div class="teams-texto">{!! \App\Services\Teams\MensageiroTeams::html($a->texto) !!}</div>
                  @if ($a->usuario)<p class="suave">Para {{ $a->usuario->nome }}.</p>@endif
                  @if ($a->erro)<p class="{{ $a->situacao === 'ignorado' ? 'suave' : 'erro' }}">{{ $a->erro }}</p>@endif
                  @if ($a->situacao === 'erro' && $a->tentativas >= \App\Services\Teams\GatilhosTeams::TENTATIVAS)<p class="suave">Desistiu após {{ $a->tentativas }} tentativas.</p>@endif
                </div>
              </details>
            </td>
            <td class="teams-uma-linha" title="{{ $a->erro }}">
              @if ($a->situacao === 'enviado')<span class="etiqueta situacao-online">Enviado</span>
              @elseif ($a->situacao === 'pendente')<span class="etiqueta situacao-inativo">Na fila</span>
              @elseif ($a->situacao === 'ignorado')<span class="etiqueta situacao-inativo">Não enviado</span>
              @else<span class="etiqueta teams-erro">Erro</span>@endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
    {{ $ultimosAvisos->links('partials.paginacao') }}
  @endif
</details>

<details class="cartao teams-grupo" id="mensagens-enviadas" data-teams-grupo>
  <summary class="teams-grupo-titulo">
    <h2>Mensagens enviadas</h2>
    <span class="suave">{{ $historico->total() }} {{ $historico->total() === 1 ? 'mensagem' : 'mensagens' }}</span>
  </summary>
  @if ($historico->isEmpty())
    <p class="suave">Nenhuma mensagem enviada ainda.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Mensagens enviadas">
      <table class="tabela teams-lista">
        <colgroup><col class="teams-col-quando"><col class="teams-col-quem"><col><col class="teams-col-situacao"><col class="teams-col-por"></colgroup>
        <thead><tr><th>Quando</th><th>Para</th><th>Mensagem</th><th>Situação</th><th>Enviada por</th></tr></thead>
        <tbody>
        @foreach ($historico as $m)
          @php($tipo = \App\Models\Teams\MensagemTeams::TIPOS[$m->destino_tipo] ?? $m->destino_tipo)
          @php($nomeGatilho = $m->gatilho ? ($catalogo[$m->gatilho->chave]['nome'] ?? '') : '')
          <tr>
            <td class="teams-uma-linha">@dataHora($m->criado_em)</td>
            <td class="teams-uma-linha" title="{{ $m->destino_nome }} ({{ $tipo }}){{ $nomeGatilho ? ' — gatilho '.$nomeGatilho : '' }}"><strong>{{ $m->destino_nome }}</strong> <span class="suave">· {{ $tipo }}</span></td>
            <td>
              <details class="teams-msg">
                <summary class="teams-uma-linha">{{ \App\Services\Teams\MensageiroTeams::resumo($m->texto) }}</summary>
                <div class="teams-msg-corpo">
                  <div class="teams-texto">{!! \App\Services\Teams\MensageiroTeams::html($m->texto) !!}</div>
                  <p class="suave">{{ $tipo }}@if ($nomeGatilho) · gatilho {{ $nomeGatilho }}@endif @if ($m->remetente_email) · enviada como {{ $m->remetente_email }}@endif</p>
                  @if ($m->erro)<p class="erro">{{ $m->erro }}</p>@endif
                </div>
              </details>
            </td>
            <td class="teams-uma-linha" title="{{ $m->erro }}">
              @if ($m->status === 'enviada')<span class="etiqueta situacao-online">Enviada</span>@else<span class="etiqueta teams-erro">Erro</span>@endif
            </td>
            @php($peloBot = in_array($m->remetente_email, array_merge([$bot['nome']], \App\Services\Teams\BotTeams::REMETENTES_ANTIGOS), true))
            <td class="teams-uma-linha" title="{{ $peloBot ? $bot['nome'] : ($m->enviadoPor?->nome ?? 'Automático (gatilho)') }}">@if ($peloBot)<span class="etiqueta teams-etq-bot">{{ $bot['nome'] }}</span>@else{{ $m->enviadoPor?->nome ?? '—' }}@endif</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
    {{ $historico->links('partials.paginacao') }}
  @endif
</details>

<script>
  // Grupos recolhidos: o do endereço (#enviar, #ultimos-avisos, #mensagens-enviadas — a paginação volta para ele) abre.
  (function () {
    function abrir() {
      var d = location.hash ? document.getElementById(location.hash.slice(1)) : null;
      if (d && d.matches('[data-teams-grupo]')) { d.open = true; }
    }
    abrir();
    window.addEventListener('hashchange', abrir);
  })();
</script>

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
<script>
  // Gatilhos: busca e filtro de situação na própria tela; a chave Ligado/Desligado troca o texto na hora.
  (function () {
    var busca = document.querySelector('[data-teams-gt-busca]'), situacao = document.querySelector('[data-teams-gt-situacao]');
    var linhas = Array.prototype.slice.call(document.querySelectorAll('[data-teams-gt]'));
    var contagem = document.querySelector('[data-teams-gt-contagem]'), vazio = document.querySelector('[data-teams-gt-vazio]');
    function semAcento(s) { return (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    function filtrar() {
      var termos = semAcento(busca.value).split(/\s+/).filter(Boolean), sit = situacao.value, vistos = 0;
      linhas.forEach(function (l) {
        var texto = semAcento(l.dataset.buscaTexto);
        var ok = termos.every(function (t) { return texto.indexOf(t) >= 0; }) && (sit === '' || (sit === 'bot' ? l.dataset.bot === '1' : l.dataset.ativo === sit));
        l.hidden = !ok; if (ok) vistos++;
      });
      contagem.textContent = vistos === linhas.length ? linhas.length + ' gatilhos' : vistos + ' de ' + linhas.length + ' gatilhos';
      vazio.hidden = vistos > 0;
    }
    if (busca) { busca.addEventListener('input', filtrar); situacao.addEventListener('change', filtrar); }
    document.querySelectorAll('.teams-chave input').forEach(function (c) {
      c.addEventListener('change', function () { c.closest('.teams-chave').querySelector('.teams-chave-texto').textContent = c.checked ? 'Ligado' : 'Desligado'; });
    });
  })();
</script>
<script>
  // Destinos dos gatilhos (18/12/2026): o botão compacto abre o quadro com a lista inteira; Cancelar/Esc desfaz o que foi
  // mexido, Salvar envia o formulário do gatilho. Marcados ficam no topo (reordena só ao abrir, para a lista não pular).
  (function () {
    function semAcento(s) { return (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    document.querySelectorAll('[data-teams-dest]').forEach(function (raiz) {
      var dlg = raiz.querySelector('[data-teams-dest-dialogo]'), abrir = raiz.querySelector('[data-teams-dest-abrir]');
      var lista = raiz.querySelector('[data-teams-dest-lista]'), busca = raiz.querySelector('[data-teams-dest-busca]');
      var vazio = raiz.querySelector('[data-teams-dest-vazio]'), contagem = raiz.querySelector('[data-teams-dest-contagem]');
      var botoes = Array.prototype.slice.call(raiz.querySelectorAll('[data-teams-dest-filtro]'));
      var itens = Array.prototype.slice.call(raiz.querySelectorAll('[data-teams-dest-item]'));
      var filtro = 'todos', guardado = [];
      function caixa(i) { return i.querySelector('input'); }
      function marcados() { return itens.filter(function (i) { return caixa(i).checked; }); }
      function nome(i) { return i.querySelector('strong').textContent.trim(); }
      function resumo() {
        var m = marcados(), n = m.length, d = raiz.dataset;
        raiz.querySelector('[data-teams-dest-total]').textContent = n ? n + ' ' + (n === 1 ? d.singular : d.plural) : d.vazio;
        raiz.querySelector('[data-teams-dest-nomes]').textContent = n
          ? m.slice(0, 3).map(function (i) { return nome(i).split(' ')[0]; }).join(', ') + (n > 3 ? '…' : '') : 'Clique para escolher';
        var av = raiz.querySelector('[data-teams-dest-avatares]');
        av.innerHTML = '';
        m.slice(0, 3).forEach(function (i) { av.appendChild(i.querySelector('.teams-dest-avatar').cloneNode(true)); });
        if (n > 3) { var mais = document.createElement('span'); mais.className = 'teams-dest-avatar teams-dest-mais'; mais.textContent = '+' + (n - 3); av.appendChild(mais); }
        var cont = raiz.querySelector('[data-teams-dest-n]'); if (cont) { cont.textContent = n; }
        if (contagem) { contagem.textContent = n + ' de ' + itens.length + ' ' + (n === 1 ? 'selecionado' : 'selecionados'); }
      }
      function mostrar() {
        var termo = semAcento(busca ? busca.value.trim() : ''), vistos = 0;
        itens.forEach(function (i) {
          var ok = termo ? semAcento(i.dataset.texto).indexOf(termo) >= 0 : (filtro === 'todos' || caixa(i).checked);
          i.hidden = !ok; if (ok) { vistos++; }
        });
        if (vazio) { vazio.hidden = vistos > 0; vazio.textContent = termo ? 'Ninguém com essa busca.' : 'Nenhum selecionado ainda: veja "Todos".'; }
        botoes.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.teamsDestFiltro === filtro && !termo ? 'true' : 'false'); });
      }
      function ordenar() {
        itens.slice().sort(function (a, b) { return (caixa(b).checked - caixa(a).checked) || nome(a).localeCompare(nome(b), 'pt-BR'); })
          .forEach(function (i) { lista.insertBefore(i, vazio); });
      }
      function cancelar() { itens.forEach(function (i, k) { caixa(i).checked = guardado[k]; }); resumo(); dlg.close(); abrir.focus(); }
      abrir.addEventListener('click', function () {
        guardado = itens.map(function (i) { return caixa(i).checked; });
        filtro = marcados().length ? 'marcados' : 'todos';
        if (busca) { busca.value = ''; }
        if (lista) { ordenar(); mostrar(); lista.scrollTop = 0; }
        resumo(); dlg.showModal(); if (busca) { busca.focus(); }
      });
      raiz.querySelectorAll('[data-teams-dest-cancelar]').forEach(function (b) { b.addEventListener('click', cancelar); });
      dlg.addEventListener('cancel', function (e) { e.preventDefault(); cancelar(); });
      dlg.addEventListener('click', function (e) { if (e.target === dlg) { cancelar(); } });
      itens.forEach(function (i) { caixa(i).addEventListener('change', resumo); });
      if (busca) { busca.addEventListener('input', mostrar); }
      botoes.forEach(function (b) { b.addEventListener('click', function () { filtro = b.dataset.teamsDestFiltro; if (busca) { busca.value = ''; } mostrar(); }); });
      resumo();
    });
  })();
</script>
@endsection
