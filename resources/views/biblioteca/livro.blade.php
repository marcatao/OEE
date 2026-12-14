@extends('layouts.portal')

@section('titulo', $livro->titulo.' · Biblioteca')

@section('conteudo')
@php($sit = $livro->situacao())
@php($aberto = $livro->emprestimoAberto)
<div class="bib">
  @include('biblioteca._nav')
  <p class="trilha"><a href="{{ route('biblioteca.index') }}">Biblioteca</a> › Livro nº {{ $livro->codigoFormatado() }}</p>

  <article class="cartao bib-ficha" aria-labelledby="bib-livro-titulo">
    <div class="bib-ficha-capa">
      @include('biblioteca._capa', ['livro' => $livro, 'classe' => 'grande'])
    </div>

    <div class="bib-ficha-dados">
      <h1 id="bib-livro-titulo">{{ $livro->titulo }}</h1>
      @if ($livro->subtitulo)<p class="bib-subtitulo">{{ $livro->subtitulo }}</p>@endif
      @if ($livro->autor)
        <p class="bib-autor">de <a href="{{ route('biblioteca.index', ['busca' => $livro->autor->nome]) }}">{{ $livro->autor->nome }}</a></p>
      @endif

      {{-- Situação: o que a pessoa precisa saber em uma linha. --}}
      <div class="bib-estado bib-estado-{{ $sit }}" role="status">
        @include('biblioteca._situacao', ['livro' => $livro])
        <span>
          @if ($comigo)
            <strong>Está com você.</strong> Devolva até {{ $comigo->devolucao_prevista->format('d/m/Y') }}{{ $comigo->atrasado() ? ' — está atrasado' : '' }}.
          @elseif ($sit === 'disponivel')
            Na estante{{ $livro->localizacao ? ' ('.$livro->localizacao->nome.')' : '' }}. Reserve e retire com a Gestão de RH.
          @elseif ($sit === 'emprestado' || $sit === 'atrasado')
            Previsto para voltar em {{ $aberto->devolucao_prevista->format('d/m/Y') }}.
            @if ($gerencia && $tamanhoFila > 0) {{ $tamanhoFila }} {{ $tamanhoFila === 1 ? 'pedido' : 'pedidos' }} esperando. @endif
          @else
            Fora do acervo{{ $livro->motivo_indisponivel ? ': '.$livro->motivo_indisponivel : '' }}.
          @endif
        </span>
      </div>

      {{-- Reserva (todos) --}}
      @if ($livro->ativo && ! $comigo)
        <div class="bib-reserva">
          @if ($minhaReserva)
            <p class="bib-na-fila">@include('layouts.partials.icone', ['nome' => 'check'])
              @if ($posicao === 1 && $sit === 'disponivel')
                <span><strong>Reservado para você.</strong> O livro está disponível: retire com a Gestão de RH.</span>
              @else
                <span><strong>Seu pedido está registrado</strong>{{ $posicao > 1 ? ' ('.$posicao.'º)' : '' }}. A Gestão de RH entrega o livro quando ele estiver com ela.</span>
              @endif
            </p>
            <form method="post" action="{{ route('biblioteca.reservas.cancelar', $minhaReserva) }}" data-confirmar-envio="Cancelar a sua reserva deste livro?">
              @csrf @method('DELETE')
              <button class="botao secundario" type="submit">Cancelar reserva</button>
            </form>
          @elseif ($sit === 'disponivel')
            <form method="post" action="{{ route('biblioteca.reservar', $livro) }}">
              @csrf
              <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'livro']) Quero ler — pedir este livro</button>
            </form>
            <small class="suave">A Gestão de RH separa o livro e entrega para você.</small>
          @else
            <p class="suave">Emprestado no momento: dá para pedir quando ele voltar.</p>
          @endif
        </div>
      @endif

      <dl class="bib-detalhes">
        @if ($livro->categoria)<div><dt>Categoria</dt><dd><a href="{{ route('biblioteca.index', ['categoria' => $livro->categoria_id]) }}">{{ $livro->categoria->nome }}</a></dd></div>@endif
        @if ($livro->editora)<div><dt>Editora</dt><dd>{{ $livro->editora->nome }}</dd></div>@endif
        @if ($livro->ano)<div><dt>Ano</dt><dd>{{ $livro->ano }}</dd></div>@endif
        @if ($livro->paginas)<div><dt>Páginas</dt><dd>{{ $livro->paginas }}</dd></div>@endif
        @if ($livro->isbn)<div><dt>ISBN</dt><dd>{{ $livro->isbn }}</dd></div>@endif
        @if ($livro->localizacao)<div><dt>Localização</dt><dd>{{ $livro->localizacao->nome }}</dd></div>@endif
        @if ($livro->doador)<div><dt>Doado por</dt><dd>{{ $livro->doador->nome }}</dd></div>@endif
        <div><dt>Número</dt><dd>{{ $livro->codigoFormatado() }}</dd></div>
      </dl>

      @if ($livro->sinopse)
        <div class="bib-sinopse">
          <h2>Sinopse</h2>
          <p>{!! nl2br(e($livro->sinopse)) !!}</p>
        </div>
      @endif

      @if ($livro->id_post)
        <p><a href="{{ route('integra.show', $livro->id_post) }}">Ver a postagem no Integra</a></p>
      @endif
    </div>
  </article>

  {{-- ===== Balcão (só a gestão da biblioteca) ===== --}}
  @if ($gerencia)
    <section class="cartao bib-balcao" aria-labelledby="bib-balcao-titulo">
      <div class="titulo-com-acao">
        <h2 id="bib-balcao-titulo">Balcão da biblioteca</h2>
        <div class="acoes">
          <a class="botao secundario pequeno" href="{{ route('biblioteca.gestao.livros.editar', $livro) }}">@include('layouts.partials.icone', ['nome' => 'engrenagem']) Editar livro</a>
          @if (! $livro->capa)
            <form method="post" action="{{ route('biblioteca.gestao.livros.capa-web', $livro) }}">
              @csrf
              <button class="botao secundario pequeno" type="submit">@include('layouts.partials.icone', ['nome' => 'globo']) Buscar capa na web</button>
            </form>
          @endif
        </div>
      </div>

      @if ($aberto)
        @php($previsto = $aberto->devolucao_prevista)
        <div class="bib-com-quem">
          @if ($aberto->usuario)@include('partials.avatar', ['usuario' => $aberto->usuario])@endif
          <div>
            <strong>Com {{ $aberto->nomeLeitor() }}</strong>
            <span class="suave">desde @dataHora($aberto->saida_em) · devolver até {{ $previsto->format('d/m/Y') }}
              @if ($aberto->prorrogacoes) · prorrogado @endif</span>
            @if ($aberto->observacao)<span class="suave">Obs.: {{ $aberto->observacao }}</span>@endif
          </div>
        </div>

        <div class="bib-balcao-acoes">
          <form method="post" action="{{ route('biblioteca.gestao.devolver', $aberto) }}" class="bib-devolver" data-bib-multa
                data-dias="{{ $previa['dias_atraso'] }}" data-inicial="{{ \App\Services\Biblioteca\RegrasBiblioteca::MULTA_INICIAL }}"
                data-por-dia="{{ \App\Services\Biblioteca\RegrasBiblioteca::MULTA_POR_DIA }}">
            @csrf
            <h3>Registrar devolução</h3>
            @if ($previa['dias_atraso'] > 0)
              <p class="texto-alerta"><strong>{{ $previa['dias_atraso'] }} {{ $previa['dias_atraso'] === 1 ? 'dia' : 'dias' }} de atraso.</strong>
                Multa: <strong data-bib-multa-valor>R$ {{ number_format($previa['multa'], 2, ',', '.') }}</strong></p>
              <label>Dias abonados (desconto)
                <input type="number" name="dias_abonados" min="0" max="{{ $previa['dias_atraso'] }}" value="0" inputmode="numeric" data-bib-abono>
              </label>
            @else
              <p class="ok">No prazo: sem multa.</p>
            @endif
            <label>Observação (estado do livro, etc.)
              <input type="text" name="observacao" maxlength="500" placeholder="Opcional">
            </label>
            <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Confirmar devolução</button>
          </form>

          <div class="bib-prorrogar">
            <h3>Prorrogar</h3>
            @if ($impedimentoProrrogar)
              <p class="suave">{{ $impedimentoProrrogar }}</p>
            @else
              <p class="suave">Nova devolução: <strong>{{ $prorrogada->format('d/m/Y') }}</strong> (+{{ \App\Services\Biblioteca\RegrasBiblioteca::PRORROGACAO_DIAS }} dias).</p>
              <form method="post" action="{{ route('biblioteca.gestao.prorrogar', $aberto) }}">
                @csrf
                <button class="botao secundario" type="submit">Prorrogar até {{ $prorrogada->format('d/m') }}</button>
              </form>
            @endif
          </div>
        </div>
      @elseif ($livro->ativo)
        <form method="post" action="{{ route('biblioteca.gestao.emprestar') }}" class="bib-emprestar">
          @csrf
          <input type="hidden" name="livro_id" value="{{ $livro->id }}">
          <h3>Emprestar este livro</h3>
          @if ($fila->isNotEmpty())
            <p class="texto-alerta">Na fila: <strong>{{ $fila->first()->usuario?->nome }}</strong> é o(a) próximo(a). Ele(a) já vem escolhido(a).</p>
          @endif
          <div class="bib-form-linha">
            <label>Para quem
              <select name="usuario_id" data-busca required data-rotulo="Para quem">
                <option value="">Escolha a pessoa…</option>
                @php($proximo = (int) ($fila->first()?->usuario_id ?? 0))
                @foreach ($leitores as $l)
                  <option value="{{ $l->id }}" @selected((int) old('usuario_id', $proximo) === (int) $l->id)>{{ $l->nome }}</option>
                @endforeach
              </select>
            </label>
            <label>Devolução prevista
              <input type="date" name="devolucao_prevista" value="{{ old('devolucao_prevista', $previstaPadrao->format('Y-m-d')) }}"
                     min="{{ \App\Models\Biblioteca\Emprestimo::hoje()->format('Y-m-d') }}">
            </label>
            <label class="bib-form-largo">Observação
              <input type="text" name="observacao" maxlength="500" placeholder="Opcional" value="{{ old('observacao') }}">
            </label>
          </div>
          <p class="suave">{{ $regras }}</p>
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'livro']) Emprestar</button>
        </form>
      @endif

      @if ($fila->isNotEmpty())
        <h3>Fila de reservas</h3>
        <ol class="bib-fila-lista">
          @foreach ($fila as $r)
            <li>
              <span>{{ $r->usuario?->nome }} <small class="suave">desde @dataHora($r->criado_em)</small></span>
              <form method="post" action="{{ route('biblioteca.reservas.cancelar', $r) }}" data-confirmar-envio="Cancelar a reserva de {{ $r->usuario?->nome }}?">
                @csrf @method('DELETE')
                <button class="botao secundario pequeno" type="submit">Cancelar</button>
              </form>
            </li>
          @endforeach
        </ol>
      @endif

      <details class="bib-situacao-livro">
        <summary>{{ $livro->ativo ? 'Tirar do acervo (extraviado, danificado…)' : 'Voltar para o acervo' }}</summary>
        <form method="post" action="{{ route('biblioteca.gestao.livros.situacao', $livro) }}" class="bib-form-linha">
          @csrf
          <input type="hidden" name="ativo" value="{{ $livro->ativo ? 0 : 1 }}">
          @if ($livro->ativo)
            <label class="bib-form-largo">Motivo
              <input type="text" name="motivo" maxlength="200" required placeholder="Ex.: extraviado, danificado, doado">
            </label>
            <button class="botao secundario" type="submit">Tirar do acervo</button>
          @else
            <p class="suave">Fora do acervo{{ $livro->motivo_indisponivel ? ': '.$livro->motivo_indisponivel : '' }}.</p>
            <button class="botao" type="submit">Voltar para o acervo</button>
          @endif
        </form>
      </details>

      @if ($historico->isNotEmpty())
        <h3>Histórico de empréstimos</h3>
        <div class="rolagem" tabindex="0" role="region" aria-label="Histórico de empréstimos deste livro">
          <table class="tabela">
            <thead><tr><th>Leitor</th><th>Saída</th><th>Previsto</th><th>Devolução</th><th class="num">Atraso</th><th class="num">Multa</th><th>Obs.</th></tr></thead>
            <tbody>
              @foreach ($historico as $h)
                <tr>
                  <td>{{ $h->nomeLeitor() }}</td>
                  <td>@dataHora($h->saida_em)</td>
                  <td>{{ $h->devolucao_prevista->format('d/m/Y') }}@if ($h->prorrogacoes) <small class="suave">(prorr.)</small>@endif</td>
                  <td>@if ($h->devolvido_em) @dataHora($h->devolvido_em) @else <span class="etiqueta bib-sit bib-sit-{{ $h->atrasado() ? 'atrasado' : 'emprestado' }}">Em aberto</span> @endif</td>
                  <td class="num">{{ $h->aberto() ? $h->diasDeAtraso() : $h->dias_atraso }}{{ $h->dias_abonados ? ' (−'.$h->dias_abonados.')' : '' }}</td>
                  <td class="num">{{ (float) $h->multa > 0 ? 'R$ '.number_format((float) $h->multa, 2, ',', '.') : '—' }}</td>
                  <td class="quebra">{{ collect([$h->observacao, $h->observacao_devolucao])->filter()->join(' · ') ?: '' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      <p class="suave"><small>Cadastrado @if ($livro->cadastrado_em) em @dataHora($livro->cadastrado_em) @endif
        @if ($livro->criadoPor) por {{ $livro->criadoPor->nome }} @endif
        {{ $livro->origem === 'intranet' ? '· veio da Intranet antiga' : '' }}
        @if ($livro->capa_origem) · capa: {{ ['intranet' => 'Intranet antiga', 'upload' => 'enviada', 'web' => 'achada na web'][$livro->capa_origem] ?? $livro->capa_origem }} @endif</small></p>
    </section>
  @endif

  @if ($doMesmoAutor->isNotEmpty())
    <section class="bib-novidades" aria-labelledby="bib-autor-titulo">
      <h2 id="bib-autor-titulo">Mais de {{ $livro->autor->nome }}</h2>
      <ul class="bib-faixa" tabindex="0" role="region" aria-label="Mais livros do mesmo autor">
        @foreach ($doMesmoAutor as $outro)
          <li><a href="{{ route('biblioteca.livro', $outro) }}" title="{{ $outro->titulo }}">
            @include('biblioteca._capa', ['livro' => $outro])
            <span>{{ \Illuminate\Support\Str::limit($outro->titulo, 40) }}</span></a></li>
        @endforeach
      </ul>
    </section>
  @endif
</div>
<script src="{{ asset('oee/js/biblioteca.js') }}?v={{ @filemtime(public_path('oee/js/biblioteca.js')) }}" defer></script>
@endsection
