{{-- Cartão animado da postagem automática "Aniversariantes do dia" no Integra (16/12/2026): confete, balões, bolo e
     as fotos (login ligado) ou iniciais, com o nome e o setor. Animações desligadas com prefers-reduced-motion.
     Parâmetros: $dia (AAAA-MM-DD local) e $post. --}}
@php
  $svc = app(\App\Services\RecursosHumanos\Aniversariantes::class);
  $data = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $dia, config('oee.fuso_exibicao'))->startOfDay();
  $pessoasDia = $svc->doDia($data);
  $semana = $svc->diaDaSemana($data->year, $data->month, $data->day);
  $mesNome = mb_strtolower(\App\Services\RecursosHumanos\Aniversariantes::MESES[$data->month]);
@endphp
<div class="aniv-post" role="img" aria-label="Aniversariantes de {{ $data->format('d/m/Y') }}: {{ $pessoasDia->map(fn ($a) => $a->nomeExibicao())->join(', ') }}">
  <span class="aniv-post-confete" aria-hidden="true">@for ($i = 1; $i <= 18; $i++)<i></i>@endfor</span>
  <span class="aniv-post-baloes" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
  <div class="aniv-post-conteudo">
    <span class="aniv-post-bolo" aria-hidden="true">🎂</span>
    <p class="aniv-post-data">{{ $semana }}, {{ $data->day }} de {{ $mesNome }}</p>
    <p class="aniv-post-titulo">Feliz aniversário!</p>
    @if ($pessoasDia->isNotEmpty())
      <ul @class(['aniv-post-pessoas', 'muitas' => $pessoasDia->count() > 4])>
        @foreach ($pessoasDia as $i => $a)
          <li style="--atraso: {{ $i * 120 }}ms">
            @include('aniversariantes._avatar', ['a' => $a, 'classe' => 'aniv-post-foto'])
            <strong>{{ $a->nomeExibicao() }}</strong>
            @if ($a->setor)<span>{{ $a->setorExibicao() }}</span>@endif
          </li>
        @endforeach
      </ul>
    @endif
    <p class="aniv-post-mensagem">Muita saúde, alegria e conquistas! Deixe o seu recado de parabéns 🎈</p>
  </div>
</div>
