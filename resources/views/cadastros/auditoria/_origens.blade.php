{{-- De onde vem o acesso a UMA página (resultado de App\Support\RegraPermissao::avaliar em $r). Quando não abre, as
     origens aparecem riscadas com o motivo ("sem efeito"). --}}
@php($motivo = \App\Support\RegraPermissao::textoBloqueio($r['bloqueio'], $r['perfil_exigido']))
@foreach ($r['origens'] as $o)
  @if ($r['pode'] || $o['tipo'] === 'todos')
    <span class="aud-origem {{ $o['tipo'] }}">{{ $o['texto'] }}</span>
  @else
    <span class="aud-origem sem-efeito" title="Não abre: {{ $motivo }}"><s>{{ $o['texto'] }}</s></span>
  @endif
@endforeach
@if (! $r['pode'] && $r['origens'] !== [] && $motivo)<span class="aud-origem sem-efeito">não abre: {{ $motivo }}</span>@endif
@if (($restrita ?? false) && $r['pode'])<span class="aud-origem restrita">Restrita</span>@endif
