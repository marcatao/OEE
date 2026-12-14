@extends('layouts.portal')

@section('titulo', 'Webmaster › Trabalhe conosco')

@section('conteudo')
@use('App\Services\Site\TrabalheConosco', 'TC')
<div class="webmaster">
  @include('webmaster._abas-trabalhe')
  @include('webmaster._aviso-smtp')

  <section class="cartao" aria-labelledby="wm-cv-titulo">
    <h2 id="wm-cv-titulo" class="wm-oculto">Currículos recebidos</h2>
    <ul class="wm-contagens" aria-label="Currículos por situação">
      @foreach (TC::SITUACOES as $valor => $rotulo)
        @php($ativo = ($filtros['situacao'] ?? '') === $valor)
        <li>
          <a href="{{ route('webmaster.trabalhe.curriculos', array_filter(array_merge($filtros, ['situacao' => $ativo ? null : $valor, 'page' => null]))) }}"
             @class(['wm-contagem', 'wm-contagem-'.TC::SELOS[$valor], 'ativo' => $ativo])>
            <strong>{{ $contagens[$valor] ?? 0 }}</strong><span>{{ $rotulo }}</span>
          </a>
        </li>
      @endforeach
    </ul>

    <form method="get" action="{{ route('webmaster.trabalhe.curriculos') }}" class="filtros wm-filtros" novalidate>
      @if (! empty($filtros['situacao']))<input type="hidden" name="situacao" value="{{ $filtros['situacao'] }}">@endif
      <label class="wm-filtro-busca">Buscar
        <input type="search" name="busca" value="{{ $filtros['busca'] ?? '' }}" maxlength="100" placeholder="Nome, e-mail, telefone, cidade ou área"></label>
      <label>Vaga
        <select name="vaga">
          <option value="">Todas</option>
          <option value="banco" @selected(($filtros['vaga'] ?? '') === 'banco')>Banco de talentos</option>
          @foreach ($vagas as $v)
            <option value="{{ $v->id }}" @selected((string) ($filtros['vaga'] ?? '') === (string) $v->id)>{{ $v->titulo }}{{ $v->excluido_em ? ' (excluída)' : '' }}</option>
          @endforeach
        </select></label>
      <label>De <input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"></label>
      <label>Até <input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"></label>
      <div class="acoes">
        <button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'filtro']) Filtrar</button>
        @if (array_filter($filtros))<a class="botao secundario" href="{{ route('webmaster.trabalhe.curriculos') }}">Limpar</a>@endif
      </div>
    </form>
    @if (empty($filtros['situacao']))<p class="suave wm-dica">Mostrando todos, menos os arquivados.</p>@endif

    @if ($lista->isEmpty())
      <div class="vazio">
        @include('layouts.partials.icone', ['nome' => 'maleta'])
        <p>{{ array_filter($filtros) ? 'Nenhum currículo com esses filtros.' : 'Nenhum currículo recebido pelo site ainda.' }}</p>
      </div>
    @else
      <ul class="wm-lista">
        @foreach ($lista as $c)
          <li class="wm-item-com-acao">
            <a href="{{ route('webmaster.trabalhe.curriculos.show', $c) }}" @class(['wm-item', 'wm-nao-lido' => ! $c->lido_em])>
              <span class="wm-item-principal">
                <span class="wm-item-nome">
                  @if (! $c->lido_em)<span class="wm-ponto-novo" title="Ainda não aberto"></span><span class="wm-oculto">Não lido:</span>@endif
                  <strong>{{ $c->nome }}</strong>
                  <span class="suave">{{ $c->cidade }}</span>
                </span>
                <span class="wm-item-resumo suave">{{ $c->email }} · {{ $c->telefone }}</span>
              </span>
              <span class="wm-item-meio">
                <span @class(['wm-chip', 'wm-chip-banco' => ! $c->oportunidade_id])>{{ $c->vaga() }}</span>
                @if ($c->area_interesse)<small class="suave">{{ $c->area_interesse }}</small>@endif
              </span>
              <span class="wm-item-fim">
                <span class="etiqueta wm-{{ TC::SELOS[$c->situacao] ?? 'neutro' }}">{{ TC::SITUACOES[$c->situacao] ?? $c->situacao }}</span>
                <small class="suave" title="@dataHora($c->recebido_em)">{{ \App\Support\UnidadePadraoTela::ha($c->recebido_em) }}</small>
                <small class="suave">{{ $c->responsavel?->nome ?? 'Sem responsável' }}</small>
                @php($dias = (int) now()->diffInDays(TC::apagarEm($c), false))
                @if ($dias <= 15)<small class="wm-aviso-falha" title="LGPD: apagado em {{ TC::apagarEm($c)->format('d/m/Y') }}">{{ $dias <= 0 ? 'Apaga na próxima madrugada' : 'Apaga em '.$dias.' d' }}</small>@endif
              </span>
            </a>
            <a class="botao secundario pequeno wm-baixar" href="{{ route('webmaster.trabalhe.curriculos.arquivo', $c) }}"
               title="Baixar {{ $c->arquivo_nome }} ({{ TC::tamanho($c->arquivo_bytes) }})" aria-label="Baixar o currículo de {{ $c->nome }}">
              @include('layouts.partials.icone', ['nome' => 'movimento']) {{ strtoupper(pathinfo($c->arquivo_nome, PATHINFO_EXTENSION)) }}
            </a>
          </li>
        @endforeach
      </ul>
      {{ $lista->links('partials.paginacao') }}
    @endif
  </section>
</div>
@endsection
