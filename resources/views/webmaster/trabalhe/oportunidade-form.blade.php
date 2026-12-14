@extends('layouts.portal')

@section('titulo', $o->exists ? 'Editar oportunidade' : 'Nova oportunidade')

@section('conteudo')
@use('App\Models\Site\Oportunidade', 'Op')
<div class="webmaster">
  <p class="trilha"><a href="{{ route('webmaster.trabalhe.oportunidades') }}">Webmaster › Trabalhe conosco › Oportunidades</a> › {{ $o->exists ? $o->titulo : 'Nova' }}</p>

  <form method="post" action="{{ $o->exists ? route('webmaster.trabalhe.oportunidades.update', $o) : route('webmaster.trabalhe.oportunidades.store') }}" class="wm-detalhe wm-form-vaga">
    @csrf
    @if ($o->exists) @method('PUT') @endif

    <div class="wm-detalhe-principal">
      <section class="cartao" aria-labelledby="wm-vaga-titulo">
        <h1 id="wm-vaga-titulo" class="wm-detalhe-titulo">{{ $o->exists ? 'Editar oportunidade' : 'Nova oportunidade' }}</h1>
        <p class="suave">Escreva como o candidato vai ler no site: frases curtas, uma informação por linha.</p>

        <div class="campos wm-campos">
          <label class="largo">Cargo / título da vaga
            <input type="text" name="titulo" maxlength="120" required value="{{ old('titulo', $o->titulo) }}" placeholder="Ex.: Auxiliar de produção" @unless ($o->exists) autofocus @endunless>
          </label>
          <label>Área
            <input type="text" name="area" maxlength="80" list="wm-areas" value="{{ old('area', $o->area) }}" placeholder="Ex.: Produção">
            <datalist id="wm-areas">@foreach ($areas as $a)<option value="{{ $a }}">@endforeach</datalist>
          </label>
          <label>Local de trabalho
            <input type="text" name="local" maxlength="100" required value="{{ old('local', $o->local) }}">
          </label>
          <label>Tipo de contratação
            <select name="tipo_contratacao" required>
              @foreach (Op::TIPOS as $valor => $rotulo)
                <option value="{{ $valor }}" @selected(old('tipo_contratacao', $o->tipo_contratacao) === $valor)>{{ $rotulo }}</option>
              @endforeach
            </select>
          </label>
          <label>Modalidade
            <select name="modalidade" required>
              @foreach (Op::MODALIDADES as $valor => $rotulo)
                <option value="{{ $valor }}" @selected(old('modalidade', $o->modalidade) === $valor)>{{ $rotulo }}</option>
              @endforeach
            </select>
          </label>
          <label class="largo">Sobre a vaga (atividades)
            <textarea name="descricao" rows="6" maxlength="6000" required data-rotulo="Sobre a vaga"
                      placeholder="O que a pessoa vai fazer no dia a dia, horário, onde fica…">{{ old('descricao', $o->descricao) }}</textarea>
          </label>
          <label class="largo"><span>Requisitos <span class="suave">(opcional)</span></span>
            <textarea name="requisitos" rows="4" maxlength="4000" placeholder="Ensino médio completo&#10;Experiência com…">{{ old('requisitos', $o->requisitos) }}</textarea>
          </label>
          <label class="largo"><span>Benefícios <span class="suave">(opcional)</span></span>
            <textarea name="beneficios" rows="3" maxlength="3000" placeholder="Vale-transporte&#10;Refeição no local&#10;Assistência médica">{{ old('beneficios', $o->beneficios) }}</textarea>
          </label>
        </div>
      </section>

      <section class="cartao" aria-labelledby="wm-vaga-destinos">
        <h2 id="wm-vaga-destinos">Quem recebe os currículos desta vaga</h2>
        <p class="suave">Cada currículo enviado para esta vaga chega por e-mail, com o arquivo anexado. Sem ninguém aqui, vai para os
          destinatários do banco de talentos{{ $bancoResumo ? ' ('.$bancoResumo.')' : '' }}.</p>
        <div class="wm-destinos-grade">
          @include('partials.escolha-multipla', ['nome' => 'usuarios[]', 'titulo' => 'Usuários do portal', 'vazio' => 'Nenhum usuário',
              'itens' => $itensUsuarios, 'busca' => 'Buscar por nome ou e-mail…', 'semItens' => 'Nenhum usuário ativo com e-mail.'])
          <label class="wm-emails">Outros e-mails
            <textarea name="emails" rows="3" maxlength="3000" placeholder="selecao@alumbra.com.br">{{ old('emails', $emails) }}</textarea>
            <small>Um por linha ou separados por vírgula.</small>
          </label>
        </div>
      </section>
    </div>

    <aside class="wm-detalhe-lado">
      <section class="cartao wm-publicacao" aria-labelledby="wm-pub-titulo">
        <h2 id="wm-pub-titulo">Publicação</h2>
        <fieldset class="wm-situacoes">
          <legend class="wm-oculto">Situação</legend>
          @foreach (['publicada' => 'Aparece no site agora', 'rascunho' => 'Guardada, ainda não aparece', 'encerrada' => 'Fora do site (vaga preenchida)'] as $valor => $explica)
            <label class="wm-situacao">
              <input type="radio" name="situacao" value="{{ $valor }}" required data-rotulo="Situação" @checked(old('situacao', $o->situacao) === $valor)>
              <span><strong>{{ Op::SITUACOES[$valor] }}</strong><small>{{ $explica }}</small></span>
            </label>
          @endforeach
        </fieldset>
        <label class="wm-prazo"><span>Inscrições até <span class="suave">(opcional)</span></span>
          <input type="date" name="publicar_ate" value="{{ old('publicar_ate', $o->publicar_ate?->format('Y-m-d')) }}" min="{{ now(config('oee.fuso_exibicao'))->format('Y-m-d') }}">
          <small class="suave">Depois deste dia a vaga sai do site sozinha.</small>
        </label>
        <div class="acoes wm-acoes-coluna">
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Gravar</button>
          <a class="botao secundario" href="{{ route('webmaster.trabalhe.oportunidades') }}">Cancelar</a>
        </div>
        @if ($o->exists)
          <p class="suave wm-auditoria"><small>Criada por {{ $o->criadoPor?->nome ?? '—' }} @dataHora($o->criado_em)@if ($o->atualizadoPor)<br>Alterada por {{ $o->atualizadoPor->nome }} @dataHora($o->atualizado_em)@endif</small></p>
        @endif
      </section>
    </aside>
  </form>
</div>
@endsection
