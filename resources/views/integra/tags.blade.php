@extends('layouts.portal')

@section('titulo', 'Assuntos do Integra')

@section('conteudo')
<section class="cartao">
  <p class="trilha"><a href="{{ route('integra.index') }}">Integra</a> › <a href="{{ route('integra.minhas', ['de' => 'todos']) }}">Postagens do mural</a></p>
  <h1>Assuntos (tags)</h1>
  <p class="suave">Os assuntos organizam o mural e aparecem como filtro. Renomear muda o nome em todas as postagens.
    Desativar tira o assunto da escolha nas postagens novas; as antigas continuam com ele. Nada é apagado.
    Quem publica também pode criar assuntos novos direto no editor.</p>

  @if ($tags->isEmpty())
    <p class="suave">Nenhum assunto cadastrado.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Assuntos do Integra">
    <table class="tabela">
      <thead><tr><th>Assunto</th><th class="num">Postagens</th><th>Criado por</th><th>Situação</th><th></th></tr></thead>
      <tbody>
      @foreach ($tags as $tag)
        @php($inativa = isset($desativadas[(int) $tag->ID_TAG]))
        <tr>
          <td>
            <form method="post" action="{{ route('integra.tags.renomear', $tag->ID_TAG) }}" class="integra-renomear" id="renomear-{{ $tag->ID_TAG }}">
              @csrf
              @method('PUT')
              <label class="visualmente-oculto" for="tag-{{ $tag->ID_TAG }}">Nome do assunto {{ $tag->ID_TAG }}</label>
              <input id="tag-{{ $tag->ID_TAG }}" type="text" name="nome" value="{{ trim($tag->NOME_TAG) }}" required
                     maxlength="{{ \App\Services\Integra\PublicacaoIntegra::TAG_MAX }}" data-rotulo="Nome do assunto">
              <button class="botao secundario" type="submit">Renomear</button>
            </form>
          </td>
          <td class="num">{{ number_format($usos[(int) $tag->ID_TAG] ?? 0, 0, ',', '.') }}</td>
          <td>{{ $tag->criador?->nome ?? '—' }}</td>
          <td>@if ($inativa)<span class="etiqueta">Desativado</span>@else<span class="ok">Ativo</span>@endif</td>
          <td>
            <form method="post" action="{{ route('integra.tags.alternar', $tag->ID_TAG) }}">
              @csrf
              @method('PATCH')
              <button class="botao secundario" type="submit">{{ $inativa ? 'Reativar' : 'Desativar' }}</button>
            </form>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>
@endsection
