@extends('layouts.portal')

@section('titulo', 'Sugestão '.$s->numero())

@section('conteudo')
@use('App\Services\Sugestoes\SugestoesMelhorias', 'S')
<div class="sugestoes">
  <section class="cartao" aria-labelledby="sug-titulo">
    <p class="trilha"><a href="{{ route('sugestoes.index', $gerencia && (int) $s->usuario_id !== (int) auth()->id() ? ['ver' => 'todas'] : []) }}">Sugestões e melhorias</a></p>
    <div class="sug-item-topo">
      <span class="suave">{{ $s->numero() }} · {{ S::TIPOS[$s->tipo] ?? $s->tipo }} · {{ $modulo }}</span>
      <span class="etiqueta sug-{{ S::SELOS[$s->situacao] ?? 'neutro' }}">{{ S::SITUACOES[$s->situacao] ?? $s->situacao }}</span>
    </div>
    <h1 id="sug-titulo" class="sug-detalhe-titulo">{{ $s->titulo }}</h1>
    <p class="sug-pessoa">
      @if ($s->autor)@include('partials.avatar', ['usuario' => $s->autor])@endif
      <span><strong>{{ $s->autor?->nome ?? '—' }}</strong>
        <small class="suave">{{ collect([$s->autor?->cargo, $s->autor?->setor])->filter()->join(' · ') }} @if ($s->autor?->cargo || $s->autor?->setor)·@endif enviada @dataHora($s->criado_em)</small></span>
    </p>
    <div class="sug-descricao">{!! nl2br(e($s->descricao)) !!}</div>
    @if ($s->arquivo)
      <figure class="sug-imagem">
        <img src="{{ route('sugestoes.imagem', $s) }}" alt="Imagem enviada com a sugestão" data-ampliar title="Clique para ampliar">
      </figure>
    @endif
    @if ($gerencia && $s->pagina)
      <p class="suave"><small>Enviada da página: <a href="{{ $s->pagina }}">{{ $s->pagina }}</a></small></p>
    @endif
  </section>

  <section class="cartao sug-resposta" aria-labelledby="sug-resposta-titulo">
    <h2 id="sug-resposta-titulo">Resposta</h2>
    @if ($s->resposta || $s->respondido_em)
      <p class="sug-pessoa">
        @if ($s->respondidoPor)@include('partials.avatar', ['usuario' => $s->respondidoPor])@endif
        <span><strong>{{ $s->respondidoPor?->nome ?? 'Equipe de Tecnologia' }}</strong>
          <small class="suave">@dataHora($s->respondido_em) · situação: {{ S::SITUACOES[$s->situacao] ?? $s->situacao }}</small></span>
      </p>
      @if ($s->resposta)<div class="sug-descricao">{!! nl2br(e($s->resposta)) !!}</div>@endif
    @else
      <p class="suave">Ainda sem resposta. Assim que a equipe analisar, você recebe o aviso no sino.</p>
    @endif

    @if ($gerencia)
      <form method="post" action="{{ route('sugestoes.responder', $s) }}" class="sug-form">
        @csrf @method('PATCH')
        <label>Situação
          <select name="situacao" required>
            @foreach (S::SITUACOES as $valor => $rotulo)
              <option value="{{ $valor }}" @selected(old('situacao', $s->situacao) === $valor)>{{ $rotulo }}</option>
            @endforeach
          </select>
        </label>
        <label class="sug-form-largo">Resposta para {{ $s->autor?->nome ?? 'quem enviou' }}
          <textarea name="resposta" rows="4" maxlength="{{ S::RESPOSTA_MAX }}" placeholder="Obrigado pela ideia! …">{{ old('resposta', $s->resposta) }}</textarea>
        </label>
        <div class="acoes sug-form-largo"><button class="botao" type="submit">Gravar e avisar</button></div>
      </form>
    @endif
  </section>
</div>
@endsection
