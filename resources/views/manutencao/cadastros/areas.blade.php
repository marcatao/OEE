@extends('layouts.portal')

@use('App\Models\Manutencao\AreaExecutante')
@section('titulo', 'Áreas executantes')

{{-- Layout novo (pedido do usuário em 21/12/2026, prévia aprovada): cabeçalho, resumo mensal por área (a conta do Painel),
     filtros (unidade no servidor; "apenas ativas" e busca no navegador), tabela e o painel lateral de edição
     (<dialog class="aex-painel">, public/oee/js/areas-executantes.js) com as MESMAS rotas de gravação. O check
     "Tocar no celular dos gestores somente máquina parada" salva sozinho (rota os.cadastros.areas.tocar). --}}
@section('conteudo')
@php
  $filtro = array_filter(['unidade' => $unidade, 'mes' => $mes]);
  $nomesUnidade = config('oee.unidades');
  $hhmm = fn ($min) => $min === null ? '—' : AreaExecutante::hhmm((int) round($min));
@endphp
<section class="cartao aex">
  <p class="trilha">Ordens de serviço › Cadastros</p>
  <div class="aex-cab">
    <div>
      <h1>Áreas executantes</h1>
      <p class="suave">Equipes responsáveis pelos serviços, metas e escalonamento.
        <button type="button" class="aex-link" data-abrir-dialogo="aex-ajuda">ⓘ Como funcionam as metas?</button></p>
    </div>
    <button type="button" class="botao" data-aex-nova>+ Nova área executante</button>
  </div>
  @include('manutencao._erros')

  <form id="aex-filtro" method="get" class="aex-filtros">
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade" data-aex-auto>
          <option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ $nomesUnidade[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <label class="aex-opcao"><input type="checkbox" checked data-aex-so-ativas> Mostrar apenas ativas</label>
    <label class="aex-busca">Buscar
      <input type="search" placeholder="Buscar por código ou nome…" data-aex-busca aria-controls="aex-tabela"></label>
    <noscript><button class="botao pequeno" type="submit">Filtrar</button></noscript>
  </form>

  <section class="aex-resumo" aria-labelledby="aex-resumo-titulo">
    <div class="aex-resumo-cab">
      <h2 id="aex-resumo-titulo">Resumo mensal por área</h2>
      <label class="aex-mes"><span class="aex-sr">Mês do resumo</span>
        <select name="mes" form="aex-filtro" data-auto-enviar aria-label="Mês do resumo">
          @foreach ($meses as $chave => $inicio)
            <option value="{{ $chave }}" @selected($mes === $chave)>{{ ucfirst($inicio->locale('pt_BR')->translatedFormat('F Y')) }}</option>
          @endforeach
        </select></label>
    </div>
    @if ($resumo === [])
      <p class="suave">Nenhuma área ativa nesta unidade.</p>
    @else
      <div class="aex-mini-cards">
        @foreach ($resumo as $r)
          <div class="aex-mini" title="OS concluídas no mês (com apontamento de horas) · médias da mesma conta do Painel">
            <div class="aex-mini-topo"><strong>{{ $r['area']->nome }}</strong><span class="etiqueta aex-selo-os">{{ $r['os'] }} OS</span></div>
            <small class="suave">Atend.: {{ $hhmm($r['atendimento']) }} · Reparo: {{ $hhmm($r['reparo']) }}</small>
          </div>
        @endforeach
      </div>
      <p class="suave aex-nota">OS concluídas no mês. Atendimento = abertura da SS → 1º apontamento; reparo = 1º apontamento → conclusão.</p>
    @endif
  </section>

  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de áreas executantes">
  <table class="tabela aex-tabela" id="aex-tabela">
    <thead>
      <tr><th rowspan="2">Código</th><th rowspan="2">Nome</th><th colspan="2" class="aex-grupo">Metas</th><th colspan="2" class="aex-grupo">Escalar diretor</th><th rowspan="2">Situação</th><th rowspan="2"><span class="aex-sr">Ações</span></th></tr>
      <tr><th>Atendimento</th><th>Reparo</th><th>Atend.</th><th>Reparo</th></tr>
    </thead>
    <tbody>
    @foreach ($areas as $a)
      @php
        $dadosArea = [
            'id' => (int) $a->id, 'unidade' => (string) $a->unidade, 'codigo' => $a->codigo, 'nome' => $a->nome, 'ativo' => (bool) $a->ativo,
            'meta_atendimento' => AreaExecutante::hhmm($a->meta_atendimento_min), 'meta_reparo' => AreaExecutante::hhmm($a->meta_reparo_min),
            'escalar_diretor_atendimento' => AreaExecutante::hhmm($a->escalar_diretor_atendimento_min),
            'escalar_diretor_reparo' => AreaExecutante::hhmm($a->escalar_diretor_reparo_min),
            'tocar' => (bool) $a->tocar_so_maquina_parada,
            'url' => route('os.cadastros.areas.update', ['area' => $a] + $filtro),
            'url_tocar' => $podeTocar($a) ? route('os.cadastros.areas.tocar', $a) : null,
        ];
      @endphp
      <tr data-aex-linha data-ativa="{{ $a->ativo ? '1' : '0' }}" data-busca-texto="{{ mb_strtolower($a->codigo.' '.$a->nome) }}" @if (! $a->ativo) hidden @endif>
        <td data-rotulo="Código"><span class="aex-codigo">{{ $a->codigo }}</span></td>
        <td data-rotulo="Nome">{{ $a->nome }} @if ($unidade === '' || $a->unidade === 'ambos')<small class="suave">· {{ $nomesUnidade[$a->unidade] ?? $a->unidade }}</small>@endif</td>
        <td data-rotulo="Meta atendimento">{{ AreaExecutante::hhmm($a->meta_atendimento_min) ?: '—' }}</td>
        <td data-rotulo="Meta reparo">{{ AreaExecutante::hhmm($a->meta_reparo_min) ?: '—' }}</td>
        <td data-rotulo="Escalar diretor — atend.">{{ $a->escala() ? (AreaExecutante::hhmm($a->escalar_diretor_atendimento_min) ?: '—') : '—' }}</td>
        <td data-rotulo="Escalar diretor — reparo">{{ $a->escala() ? (AreaExecutante::hhmm($a->escalar_diretor_reparo_min) ?: '—') : '—' }}</td>
        <td data-rotulo="Situação"><span class="etiqueta {{ $a->ativo ? 'aex-ativa' : 'aex-inativa' }}">● {{ $a->ativo ? 'Ativa' : 'Inativa' }}</span></td>
        <td><button type="button" class="botao secundario pequeno" data-aex-editar="{{ json_encode($dadosArea) }}">✎ Editar</button></td>
      </tr>
    @endforeach
      <tr data-aex-vazio hidden><td colspan="8" class="suave">Nenhuma área encontrada.</td></tr>
    </tbody>
  </table>
  </div>
</section>

{{-- Painel lateral de edição (inclusão e alteração). --}}
<dialog class="aex-painel" id="aex-painel" aria-labelledby="aex-painel-titulo"
  data-url-nova="{{ route('os.cadastros.areas.store', $filtro) }}" data-unidade-padrao="{{ $unidadePadrao }}" data-csrf="{{ csrf_token() }}"
  @if ($errors->any() && old('_aex_area') !== null) data-aex-reabrir="{{ json_encode(collect(old())->except('_token', '_method')->all()) }}" @endif>
  <form method="post" id="aex-form" class="aex-form" data-aex-form>
    @csrf
    <input type="hidden" name="_method" value="put" data-aex-metodo disabled>
    <input type="hidden" name="_aex_area" value="nova" data-aex-id>
    <div class="aex-painel-cab">
      <h2 id="aex-painel-titulo" data-aex-titulo>Nova área executante</h2>
      <button type="button" class="aex-fechar" data-aex-fechar aria-label="Fechar">✕</button>
    </div>
    <div class="aex-painel-corpo">
      <fieldset>
        <legend>Dados básicos</legend>
        <label>Unidade
          <select name="unidade" required data-aex-campo="unidade">
            @foreach ($opcoesUnidade as $valor => $rotulo)<option value="{{ $valor }}">{{ $rotulo }}</option>@endforeach
          </select></label>
        <label>Código<input name="codigo" required maxlength="20" data-aex-campo="codigo" autocomplete="off"></label>
        <label>Nome<input name="nome" required maxlength="80" data-aex-campo="nome" autocomplete="off"></label>
        <div class="aex-seg-grupo" role="radiogroup" aria-labelledby="aex-situacao">
          <span id="aex-situacao" class="aex-rotulo">Situação</span>
          <div class="aex-seg">
            <input type="radio" name="ativo" value="1" id="aex-ativa" data-aex-campo="ativo" checked><label for="aex-ativa">Ativa</label>
            <input type="radio" name="ativo" value="0" id="aex-inativa" data-aex-campo="ativo"><label for="aex-inativa">Inativa</label>
          </div>
        </div>
        <div class="aex-tocar" data-aex-tocar hidden>
          <label class="aex-opcao"><input type="checkbox" data-aex-tocar-check>
            <span><strong>Tocar no celular dos gestores somente máquina parada</strong><br>
              <small class="suave">Marcado: o toque do escalonamento no aplicativo do Gestor de Manutenção e do Diretor Industrial só vale
                para chamados com "Máquina parada"; desmarcado: todos. O aviso no portal continua para todos. Salva sozinho ao clicar.</small></span></label>
          <p class="aex-salvo" data-aex-tocar-situacao role="status" aria-live="polite"></p>
        </div>
      </fieldset>
      <fieldset>
        <legend>Metas de tempo (hh:mm)</legend>
        <div class="aex-dupla">
          <label>Atendimento<input name="meta_atendimento" maxlength="8" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" data-aex-campo="meta_atendimento" aria-label="Meta de atendimento (horas:minutos)"></label>
          <label>Reparo<input name="meta_reparo" maxlength="8" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" data-aex-campo="meta_reparo" aria-label="Meta de reparo (horas:minutos)"></label>
        </div>
      </fieldset>
      <fieldset data-aex-escalar>
        <legend>Escalonamento diretor (+hh:mm)</legend>
        <div class="aex-dupla">
          <label>Atendimento<input name="escalar_diretor_atendimento" maxlength="8" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" data-aex-campo="escalar_diretor_atendimento" aria-label="Escalar ao diretor — atendimento (horas:minutos depois do aviso ao gestor)"></label>
          <label>Reparo<input name="escalar_diretor_reparo" maxlength="8" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" data-aex-campo="escalar_diretor_reparo" aria-label="Escalar ao diretor — reparo (horas:minutos depois do aviso ao gestor)"></label>
        </div>
        <small class="suave" data-aex-escalar-texto>Depois do aviso ao Gestor de Manutenção. Vazio = não escala ao diretor.</small>
      </fieldset>
    </div>
    <div class="aex-painel-rodape">
      <button type="button" class="botao secundario" data-aex-fechar>Cancelar</button>
      <button type="submit" class="botao">Salvar alterações</button>
    </div>
  </form>
</dialog>

{{-- "Como funcionam as metas?" --}}
<dialog class="dialogo aex-ajuda" id="aex-ajuda" aria-labelledby="aex-ajuda-titulo">
  <h2 id="aex-ajuda-titulo">Como funcionam as metas?</h2>
  <ul class="aex-ajuda-lista">
    <li><strong>Meta de atendimento</strong>: da abertura da SS ao 1º apontamento de horas na OS.</li>
    <li><strong>Meta de reparo</strong>: do 1º apontamento de horas à conclusão da OS.</li>
    <li><strong>Escalonamento ao diretor</strong> (só na unidade Manutenção): passou da meta, o Gestor de Manutenção é avisado; passado o
      tempo <strong>+hh:mm</strong> depois desse aviso, o Diretor Industrial também. Vazio = não escala; área sem meta = sem escalonamento.</li>
    <li><strong>Tocar no celular somente máquina parada</strong>: o aviso no portal vale para todos os chamados; o toque no aplicativo dos gestores
      segue o check de cada área.</li>
  </ul>
  <div class="acoes"><button type="button" class="botao" data-fechar-dialogo>Entendi</button></div>
</dialog>
<script src="{{ asset('oee/js/areas-executantes.js') }}?v={{ @filemtime(public_path('oee/js/areas-executantes.js')) }}" defer></script>
@endsection
